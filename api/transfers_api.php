<?php
declare(strict_types=1);
/** Move stock between two storages of the group. Admin only. Batches move with their expiry/batch number. */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stock.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/sales_helpers.php';
require_admin_or_die();

$action = $_REQUEST['action'] ?? '';
$gid = require_active_group_or_die();
$me = (int)$_SESSION['user_id'];

try {
    switch ($action) {
        case 'list': {
            $s = $pdo->prepare("SELECT t.id, t.created_at, t.note, f.name AS from_name, d.name AS to_name, " . USER_DISPLAY . " AS by_name,
                                       (SELECT GROUP_CONCAT(CONCAT(i.name, ' × ', i.qty) SEPARATOR '، ') FROM transfer_items i WHERE i.transfer_id = t.id) AS items
                                FROM transfers t JOIN storages f ON f.id = t.from_storage_id JOIN storages d ON d.id = t.to_storage_id JOIN users u ON u.id = t.created_by
                                WHERE t.group_id = :g ORDER BY t.id DESC LIMIT 300");
            $s->execute([':g' => $gid]);
            json_out(['ok' => true, 'transfers' => $s->fetchAll()]);
        }

        case 'create': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $from = (int)($_POST['from_storage_id'] ?? 0);
            $to = (int)($_POST['to_storage_id'] ?? 0);
            $note = clean_text($_POST['note'] ?? null, 255);
            $items = json_decode((string)($_POST['items'] ?? '[]'), true);
            if ($from === $to) json_out(['ok' => false, 'error' => 'اختار مخزنين مختلفين'], 400);
            $s = $pdo->prepare('SELECT COUNT(*) FROM storages WHERE id IN (:a, :b) AND group_id = :g');
            $s->execute([':a' => $from, ':b' => $to, ':g' => $gid]);
            if ((int)$s->fetchColumn() !== 2) json_out(['ok' => false, 'error' => 'اختار المخزنين'], 400);
            if (!is_array($items) || !$items) json_out(['ok' => false, 'error' => 'ضيف أصناف'], 400);

            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO transfers (group_id, from_storage_id, to_storage_id, note, created_by) VALUES (:g, :f, :t, :n, :u)')
                ->execute([':g' => $gid, ':f' => $from, ':t' => $to, ':n' => $note, ':u' => $me]);
            $tid = (int)$pdo->lastInsertId();
            $get = $pdo->prepare('SELECT id, name, price, discount_pct FROM medicines WHERE id = :id AND storage_id = :s FOR UPDATE');
            $ins = $pdo->prepare('INSERT INTO transfer_items (transfer_id, name, from_medicine_id, to_medicine_id, batch_no, expiry_date, qty) VALUES (:t, :n, :f, :d, :b, :e, :q)');
            $names = [];
            foreach ($items as $it) {
                $mid = (int)($it['medicine_id'] ?? 0);
                $qty = (int)ar_normalize((string)($it['qty'] ?? 0));
                if ($qty <= 0) continue;
                $get->execute([':id' => $mid, ':s' => $from]);
                $m = $get->fetch();
                if (!$m) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'صنف مش في المخزن ده'], 400); }
                $taken = stock_take_any($pdo, $mid, $qty);
                if ($taken === null) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الكمية مش كفاية: ' . $m['name']], 400); }
                $dest = medicine_in_storage($pdo, $to, $m['name'], (float)$m['price'], (float)$m['discount_pct']);
                foreach ($taken as [, $tq, $bno, $exp]) {
                    stock_add($pdo, $dest, $bno, $exp, $tq);
                    $ins->execute([':t' => $tid, ':n' => $m['name'], ':f' => $mid, ':d' => $dest, ':b' => $bno, ':e' => $exp, ':q' => $tq]);
                }
                $names[] = $m['name'] . ' × ' . $qty;
            }
            if (!$names) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'ضيف أصناف'], 400); }
            $pdo->commit();
            audit($pdo, 'transfer_create', 'transfer', $tid, implode('، ', $names));
            json_out(['ok' => true, 'id' => $tid]);
        }

        default:
            json_out(['ok' => false, 'error' => 'إجراء غير معروف'], 400);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
