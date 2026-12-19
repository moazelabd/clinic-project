<?php
declare(strict_types=1);
/** Purchase invoices (goods received into one of our storages). Admin only. */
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
        case 'suppliers': {
            $s = $pdo->prepare('SELECT DISTINCT supplier FROM purchases WHERE group_id = :g ORDER BY supplier');
            $s->execute([':g' => $gid]);
            json_out(['ok' => true, 'suppliers' => $s->fetchAll(PDO::FETCH_COLUMN)]);
        }

        case 'list': {
            $s = $pdo->prepare("SELECT p.id, p.supplier, p.supplier_invoice_no, p.total, p.created_at, st.name AS storage, " . USER_DISPLAY . " AS by_name,
                                       (SELECT COUNT(*) FROM purchase_items i WHERE i.purchase_id = p.id) AS items
                                FROM purchases p JOIN storages st ON st.id = p.storage_id JOIN users u ON u.id = p.created_by
                                WHERE p.group_id = :g ORDER BY p.id DESC LIMIT 300");
            $s->execute([':g' => $gid]);
            json_out(['ok' => true, 'purchases' => $s->fetchAll()]);
        }

        case 'create': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $storageId = (int)($_POST['storage_id'] ?? 0);
            $supplier = clean_text($_POST['supplier'] ?? null, 200);
            $supInv = clean_text($_POST['supplier_invoice_no'] ?? null, 60);
            $note = clean_text($_POST['note'] ?? null, 255);
            $items = json_decode((string)($_POST['items'] ?? '[]'), true);
            if (!$supplier) json_out(['ok' => false, 'error' => 'اكتب اسم المورد'], 400);
            if (!is_array($items) || !$items || count($items) > 300) json_out(['ok' => false, 'error' => 'الفاتورة فاضية'], 400);
            $s = $pdo->prepare('SELECT id FROM storages WHERE id = :id AND group_id = :g');
            $s->execute([':id' => $storageId, ':g' => $gid]);
            if (!$s->fetch()) json_out(['ok' => false, 'error' => 'اختار المخزن'], 400);

            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO purchases (group_id, storage_id, supplier, supplier_invoice_no, total, note, created_by) VALUES (:g, :s, :sup, :inv, 0, :n, :u)')
                ->execute([':g' => $gid, ':s' => $storageId, ':sup' => $supplier, ':inv' => $supInv, ':n' => $note, ':u' => $me]);
            $pid = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO purchase_items (purchase_id, medicine_id, batch_id, name, batch_no, expiry_date, qty, cost, discount_pct, line_total)
                                  VALUES (:p, :m, :b, :n, :bn, :e, :q, :c, :d, :t)');
            $total = 0.0;
            foreach ($items as $it) {
                $name = clean_text($it['name'] ?? null, 200);
                $qty = (int)ar_normalize((string)($it['qty'] ?? 0));
                $cost = round((float)ar_normalize((string)($it['cost'] ?? 0)), 2);
                $pct = min(100, max(0, round((float)ar_normalize((string)($it['discount_pct'] ?? 0)), 2)));
                $sell = round((float)ar_normalize((string)($it['sell_price'] ?? 0)), 2);
                if (!$name || $qty <= 0 || $cost < 0) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'بيانات صنف ناقصة'], 400); }
                $mid = medicine_in_storage($pdo, $storageId, $name, $sell);
                if ($sell > 0) $pdo->prepare('UPDATE medicines SET price = :p WHERE id = :id')->execute([':p' => $sell, ':id' => $mid]);
                $bno = clean_text($it['batch_no'] ?? null, 50);
                $exp = clean_date($it['expiry_date'] ?? null);
                $bid = stock_add($pdo, $mid, $bno, $exp, $qty);
                $line = round($qty * $cost * (100 - $pct) / 100, 2);
                $total += $line;
                $ins->execute([':p' => $pid, ':m' => $mid, ':b' => $bid, ':n' => $name, ':bn' => $bno, ':e' => $exp, ':q' => $qty, ':c' => $cost, ':d' => $pct, ':t' => $line]);
            }
            $pdo->prepare('UPDATE purchases SET total = :t WHERE id = :id')->execute([':t' => round($total, 2), ':id' => $pid]);
            $pdo->commit();
            audit($pdo, 'purchase_create', 'purchase', $pid, $supplier . ' · ' . number_format($total, 2));
            json_out(['ok' => true, 'id' => $pid]);
        }

        default:
            json_out(['ok' => false, 'error' => 'إجراء غير معروف'], 400);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
