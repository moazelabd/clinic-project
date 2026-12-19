<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sales_helpers.php';

$action = $_REQUEST['action'] ?? '';
$gid = require_active_group_or_die();
$me = (int)$_SESSION['user_id'];

try {
    switch ($action) {

        // Medicines from every storage of the group, for the sell screen search.
        case 'search_medicines': {
            $q = clean_text($_GET['q'] ?? null, 150);
            if ($q === null) json_out(['ok' => true, 'medicines' => []]);
            $n = ar_sql('m.name');
            $stmt = $pdo->prepare(
                "SELECT m.id, m.name, m.stock, m.price, m.discount_pct, m.expiry_date, m.batch_no, s.name AS storage_name
                 FROM medicines m JOIN storages s ON s.id = m.storage_id
                 WHERE s.group_id = :g AND $n LIKE :q
                 ORDER BY ($n LIKE :p) DESC, m.name LIMIT 20"
            );
            $stmt->execute([':g' => $gid, ':q' => ar_like($q), ':p' => ar_like($q, true)]);
            json_out(['ok' => true, 'medicines' => $stmt->fetchAll()]);
        }

        case 'sellers': {
            if (!is_admin()) json_out(['ok' => true, 'sellers' => []]);
            json_out(['ok' => true, 'sellers' => group_members($pdo, $gid)]);
        }

        case 'create': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $items = json_decode((string)($_POST['items'] ?? '[]'), true);
            if (!is_array($items) || count($items) === 0 || count($items) > 200) {
                json_out(['ok' => false, 'error' => 'الفاتورة فاضية'], 400);
            }

            // Regular users always sell as themselves; admin may pick a member of the group.
            $sellerId = $me;
            if (is_admin() && !empty($_POST['seller_id'])) {
                $sellerId = (int)$_POST['seller_id'];
                $ids = array_map(fn($u) => (int)$u['id'], group_members($pdo, $gid));
                if ($sellerId !== $me && !in_array($sellerId, $ids, true)) {
                    json_out(['ok' => false, 'error' => 'البائع مش في الجروب'], 400);
                }
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT id, balance FROM customers WHERE id = :id AND group_id = :g FOR UPDATE');
            $stmt->execute([':id' => $customerId, ':g' => $gid]);
            $customer = $stmt->fetch();
            if (!$customer) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'اختار المخزن'], 400); }

            $medStmt = $pdo->prepare(
                'SELECT m.id, m.name, m.stock, m.price, m.discount_pct, m.expiry_date, m.batch_no FROM medicines m
                 JOIN storages s ON s.id = m.storage_id
                 WHERE m.id = :id AND s.group_id = :g FOR UPDATE'
            );
            $lines = [];
            $subtotal = 0.0; $discountTotal = 0.0;
            foreach ($items as $it) {
                $mid = (int)($it['medicine_id'] ?? 0);
                $qty = (int)($it['qty'] ?? 0);
                $price = round((float)($it['price'] ?? 0), 2);
                $pct = round((float)($it['discount_pct'] ?? 0), 2);
                if ($qty <= 0 || $price < 0 || $pct < 0 || $pct > 100) {
                    $pdo->rollBack(); json_out(['ok' => false, 'error' => 'قيم غير صحيحة في الأصناف'], 400);
                }
                $medStmt->execute([':id' => $mid, ':g' => $gid]);
                $m = $medStmt->fetch();
                if (!$m) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'صنف غير موجود'], 400); }
                if ($m['expiry_date'] !== null && $m['expiry_date'] < date('Y-m-d')) {
                    $pdo->rollBack();
                    json_out(['ok' => false, 'error' => 'الصنف ده صلاحيته منتهية: ' . $m['name']], 400);
                }
                if ((int)$m['stock'] < $qty) {
                    $pdo->rollBack();
                    json_out(['ok' => false, 'error' => 'الستوك مش كفاية: ' . $m['name'] . ' (متاح ' . $m['stock'] . ')'], 400);
                }
                // Sellers can't change the price, and their discount can't exceed the item's set discount.
                if (!is_admin()) {
                    $price = round((float)$m['price'], 2);
                    if ($pct > (float)$m['discount_pct']) {
                        $pdo->rollBack();
                        json_out(['ok' => false, 'error' => 'أقصى خصم على ' . $m['name'] . ' هو ' . (float)$m['discount_pct'] . '%'], 400);
                    }
                }
                $gross = round($qty * $price, 2);
                $disc = round($gross * $pct / 100, 2);
                $subtotal += $gross; $discountTotal += $disc;
                $lines[] = [$m, $qty, $price, $pct, $disc, round($gross - $disc, 2)];
            }
            $total = round($subtotal - $discountTotal, 2);
            $prev = (float)$customer['balance'];

            $stmt = $pdo->prepare(
                'INSERT INTO sales (group_id, customer_id, seller_id, created_by, subtotal, discount_total, total, prev_balance)
                 VALUES (:g, :c, :s, :by, :sub, :d, :t, :prev)'
            );
            $stmt->execute([':g' => $gid, ':c' => $customerId, ':s' => $sellerId, ':by' => $me,
                ':sub' => $subtotal, ':d' => $discountTotal, ':t' => $total, ':prev' => $prev]);
            $saleId = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare(
                'INSERT INTO sale_items (sale_id, medicine_id, name, expiry_date, batch_no, qty, price, discount_pct, discount_amount, line_total)
                 VALUES (:sid, :mid, :n, :e, :b, :q, :p, :pct, :d, :t)'
            );
            $dec = $pdo->prepare('UPDATE medicines SET stock = stock - :q WHERE id = :id');
            foreach ($lines as [$m, $qty, $price, $pct, $disc, $lineTotal]) {
                $ins->execute([':sid' => $saleId, ':mid' => $m['id'], ':n' => $m['name'], ':e' => $m['expiry_date'],
                    ':b' => $m['batch_no'], ':q' => $qty, ':p' => $price, ':pct' => $pct, ':d' => $disc, ':t' => $lineTotal]);
                $dec->execute([':q' => $qty, ':id' => $m['id']]);
            }
            $pdo->prepare('UPDATE customers SET balance = balance + :t WHERE id = :id')
                ->execute([':t' => $total, ':id' => $customerId]);

            $pdo->commit();
            json_out(['ok' => true, 'id' => $saleId]);
        }

        // Admin: cancel a whole invoice — stock goes back, the customer's debt goes down.
        case 'cancel': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            $reason = clean_text($_POST['reason'] ?? null, 255);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT id, customer_id, total, status FROM sales WHERE id = :id AND group_id = :g FOR UPDATE");
            $stmt->execute([':id' => $id, ':g' => $gid]);
            $sale = $stmt->fetch();
            if (!$sale) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الفاتورة مش موجودة'], 404); }
            if ($sale['status'] !== 'active') { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الفاتورة دي ملغاة قبل كده'], 400); }
            $items = $pdo->prepare('SELECT medicine_id, qty FROM sale_items WHERE sale_id = :id');
            $items->execute([':id' => $id]);
            $back = $pdo->prepare('UPDATE medicines SET stock = stock + :q WHERE id = :m');
            foreach ($items->fetchAll() as $it) {
                if ($it['medicine_id'] !== null) $back->execute([':q' => $it['qty'], ':m' => $it['medicine_id']]);
            }
            $pdo->prepare('UPDATE customers SET balance = balance - :t WHERE id = :c')
                ->execute([':t' => $sale['total'], ':c' => $sale['customer_id']]);
            $pdo->prepare("UPDATE sales SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = :u, cancel_reason = :r WHERE id = :id")
                ->execute([':u' => $me, ':r' => $reason, ':id' => $id]);
            $pdo->commit();
            json_out(['ok' => true]);
        }

        case 'list': {
            $from = $_GET['from'] ?? date('Y-m-d');
            $to = $_GET['to'] ?? $from;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                json_out(['ok' => false, 'error' => 'تاريخ غير صحيح'], 400);
            }
            $where = 's.group_id = :g AND s.created_at >= :f AND s.created_at < DATE_ADD(:t, INTERVAL 1 DAY)';
            $params = [':g' => $gid, ':f' => $from, ':t' => $to];
            if (!is_admin()) {
                $where .= ' AND s.seller_id = :me'; $params[':me'] = $me;
            } elseif (!empty($_GET['seller_id'])) {
                $where .= ' AND s.seller_id = :sel'; $params[':sel'] = (int)$_GET['seller_id'];
            }
            $q = clean_text($_GET['q'] ?? null, 100);
            if ($q !== null) {
                $where .= ' AND (' . ar_sql('c.name') . ' LIKE :q OR s.id = :qid)';
                $params[':q'] = ar_like($q);
                $params[':qid'] = (int)ar_normalize($q);
            }
            $stmt = $pdo->prepare(
                "SELECT s.id, s.created_at, s.total, s.status, c.name AS customer, " . USER_DISPLAY . " AS seller,
                        (SELECT COUNT(*) FROM sale_items i WHERE i.sale_id = s.id) AS items
                 FROM sales s JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = s.seller_id
                 WHERE $where ORDER BY s.id DESC LIMIT 500"
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $sum = array_sum(array_map(fn($r) => $r['status'] === 'active' ? (float)$r['total'] : 0, $rows));
            json_out(['ok' => true, 'sales' => $rows, 'total' => round($sum, 2)]);
        }

        default:
            json_out(['ok' => false, 'error' => 'إجراء غير معروف'], 400);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
