<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sales_helpers.php';
require_once __DIR__ . '/../includes/stock.php';
require_once __DIR__ . '/../includes/audit.php';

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
                "SELECT m.id, m.name, m.price, m.discount_pct, s.name AS storage_name,
                        COALESCE((SELECT SUM(b.qty) FROM medicine_batches b WHERE b.medicine_id = m.id AND (b.expiry_date IS NULL OR b.expiry_date >= CURDATE())), 0) AS stock,
                        COALESCE((SELECT SUM(b.qty) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.expiry_date < CURDATE()), 0) AS expired_qty,
                        (SELECT MIN(b.expiry_date) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.qty > 0 AND b.expiry_date >= CURDATE()) AS expiry_date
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
                'SELECT m.id, m.name, m.price, m.discount_pct FROM medicines m
                 JOIN storages s ON s.id = m.storage_id
                 WHERE m.id = :id AND s.group_id = :g FOR UPDATE'
            );
            // Merge repeated lines of the same medicine+price+discount.
            $want = [];
            foreach ($items as $it) {
                $mid = (int)($it['medicine_id'] ?? 0);
                $qty = (int)($it['qty'] ?? 0);
                $price = round((float)($it['price'] ?? 0), 2);
                $pct = round((float)($it['discount_pct'] ?? 0), 2);
                if ($mid <= 0 || $qty <= 0 || $price < 0 || $pct < 0 || $pct > 100) {
                    $pdo->rollBack(); json_out(['ok' => false, 'error' => 'قيم غير صحيحة في الأصناف'], 400);
                }
                $want[] = [$mid, $qty, $price, $pct];
            }

            $lines = [];   // one line per batch taken (FEFO), like the paper invoice
            $subtotal = 0.0; $discountTotal = 0.0;
            foreach ($want as [$mid, $qty, $price, $pct]) {
                $medStmt->execute([':id' => $mid, ':g' => $gid]);
                $m = $medStmt->fetch();
                if (!$m) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'صنف غير موجود'], 400); }
                // Sellers can't change the price, and their discount can't exceed the item's set discount.
                if (!is_admin()) {
                    $price = round((float)$m['price'], 2);
                    if ($pct > (float)$m['discount_pct']) {
                        $pdo->rollBack();
                        json_out(['ok' => false, 'error' => 'أقصى خصم على ' . $m['name'] . ' هو ' . (float)$m['discount_pct'] . '%'], 400);
                    }
                }
                $taken = stock_take_fefo($pdo, $mid, $qty);
                if ($taken === null) {
                    $avail = stock_sellable($pdo, $mid);
                    $pdo->rollBack();
                    json_out(['ok' => false, 'error' => 'الستوك الصالح مش كفاية: ' . $m['name'] . ' (متاح ' . $avail . ')'], 400);
                }
                foreach ($taken as [$bid, $tq, $bno, $exp]) {
                    $gross = round($tq * $price, 2);
                    $disc = round($gross * $pct / 100, 2);
                    $subtotal += $gross; $discountTotal += $disc;
                    $lines[] = [$m, $bid, $bno, $exp, $tq, $price, $pct, $disc, round($gross - $disc, 2)];
                }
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
                'INSERT INTO sale_items (sale_id, medicine_id, batch_id, name, expiry_date, batch_no, qty, price, discount_pct, discount_amount, line_total)
                 VALUES (:sid, :mid, :bid, :n, :e, :b, :q, :p, :pct, :d, :t)'
            );
            foreach ($lines as [$m, $bid, $bno, $exp, $tq, $price, $pct, $disc, $lineTotal]) {
                $ins->execute([':sid' => $saleId, ':mid' => $m['id'], ':bid' => $bid, ':n' => $m['name'], ':e' => $exp,
                    ':b' => $bno, ':q' => $tq, ':p' => $price, ':pct' => $pct, ':d' => $disc, ':t' => $lineTotal]);
            }
            $pdo->prepare('UPDATE customers SET balance = balance + :t WHERE id = :id')
                ->execute([':t' => $total, ':id' => $customerId]);

            $pdo->commit();
            audit($pdo, 'sale_create', 'sale', $saleId, 'العميل #' . $customerId . ' · ' . number_format($total, 2));
            json_out(['ok' => true, 'id' => $saleId]);
        }

        // Admin: cancel a whole invoice — whatever wasn't returned yet goes back to stock and off the debt.
        case 'cancel': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            $reason = clean_text($_POST['reason'] ?? null, 255);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT id, customer_id, total, returned_total, status FROM sales WHERE id = :id AND group_id = :g FOR UPDATE");
            $stmt->execute([':id' => $id, ':g' => $gid]);
            $sale = $stmt->fetch();
            if (!$sale) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الفاتورة مش موجودة'], 404); }
            if ($sale['status'] !== 'active') { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الفاتورة دي ملغاة قبل كده'], 400); }
            $items = $pdo->prepare('SELECT medicine_id, batch_no, expiry_date, qty, returned_qty FROM sale_items WHERE sale_id = :id');
            $items->execute([':id' => $id]);
            foreach ($items->fetchAll() as $it) {
                $left = (int)$it['qty'] - (int)$it['returned_qty'];
                if ($it['medicine_id'] !== null && $left > 0 && medicine_exists($pdo, (int)$it['medicine_id'])) {
                    stock_add($pdo, (int)$it['medicine_id'], $it['batch_no'], $it['expiry_date'], $left);
                }
            }
            $refund = round((float)$sale['total'] - (float)$sale['returned_total'], 2);
            $pdo->prepare('UPDATE customers SET balance = balance - :t WHERE id = :c')
                ->execute([':t' => $refund, ':c' => $sale['customer_id']]);
            $pdo->prepare("UPDATE sales SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = :u, cancel_reason = :r WHERE id = :id")
                ->execute([':u' => $me, ':r' => $reason, ':id' => $id]);
            $pdo->commit();
            audit($pdo, 'sale_cancel', 'sale', $id, ($reason ?? '') . ' · ' . number_format($refund, 2));
            json_out(['ok' => true]);
        }

        // Items of one invoice with what can still be returned (for the return screen).
        case 'detail': {
            $id = (int)($_GET['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT s.id, s.status, s.total, s.returned_total, s.seller_id, c.name AS customer FROM sales s JOIN customers c ON c.id = s.customer_id WHERE s.id = :id AND s.group_id = :g");
            $stmt->execute([':id' => $id, ':g' => $gid]);
            $sale = $stmt->fetch();
            if (!$sale || (!is_admin() && (int)$sale['seller_id'] !== $me)) json_out(['ok' => false, 'error' => 'الفاتورة مش موجودة'], 404);
            $stmt = $pdo->prepare('SELECT id, name, batch_no, expiry_date, qty, returned_qty, price, discount_pct, line_total FROM sale_items WHERE sale_id = :id ORDER BY id');
            $stmt->execute([':id' => $id]);
            json_out(['ok' => true, 'sale' => $sale, 'items' => $stmt->fetchAll()]);
        }

        // Admin: partial return — chosen quantities go back to stock, their value comes off the debt.
        case 'return': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            $reason = clean_text($_POST['reason'] ?? null, 255);
            $want = json_decode((string)($_POST['items'] ?? '[]'), true);
            if (!is_array($want) || !$want) json_out(['ok' => false, 'error' => 'اختار الكميات اللي هترجع'], 400);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT id, customer_id, status FROM sales WHERE id = :id AND group_id = :g FOR UPDATE");
            $stmt->execute([':id' => $id, ':g' => $gid]);
            $sale = $stmt->fetch();
            if (!$sale) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الفاتورة مش موجودة'], 404); }
            if ($sale['status'] !== 'active') { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الفاتورة ملغاة'], 400); }
            $get = $pdo->prepare('SELECT * FROM sale_items WHERE id = :i AND sale_id = :s FOR UPDATE');
            $rows = []; $total = 0.0;
            foreach ($want as $w) {
                $iid = (int)($w['item_id'] ?? 0); $q = (int)($w['qty'] ?? 0);
                if ($q <= 0) continue;
                $get->execute([':i' => $iid, ':s' => $id]);
                $it = $get->fetch();
                if (!$it) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'صنف مش في الفاتورة'], 400); }
                $left = (int)$it['qty'] - (int)$it['returned_qty'];
                if ($q > $left) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'أقصى مرتجع من ' . $it['name'] . ' هو ' . $left], 400); }
                // value per unit after this line's discount
                $amount = round((float)$it['line_total'] * $q / (int)$it['qty'], 2);
                $rows[] = [$it, $q, $amount];
                $total += $amount;
            }
            if (!$rows) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'اختار الكميات اللي هترجع'], 400); }
            $total = round($total, 2);
            $pdo->prepare('INSERT INTO sale_returns (group_id, sale_id, customer_id, total, reason, created_by) VALUES (:g, :s, :c, :t, :r, :u)')
                ->execute([':g' => $gid, ':s' => $id, ':c' => $sale['customer_id'], ':t' => $total, ':r' => $reason, ':u' => $me]);
            $rid = (int)$pdo->lastInsertId();
            $insR = $pdo->prepare('INSERT INTO sale_return_items (return_id, sale_item_id, qty, amount) VALUES (:r, :i, :q, :a)');
            $upd = $pdo->prepare('UPDATE sale_items SET returned_qty = returned_qty + :q WHERE id = :i');
            $names = [];
            foreach ($rows as [$it, $q, $amount]) {
                $insR->execute([':r' => $rid, ':i' => $it['id'], ':q' => $q, ':a' => $amount]);
                $upd->execute([':q' => $q, ':i' => $it['id']]);
                if ($it['medicine_id'] !== null && medicine_exists($pdo, (int)$it['medicine_id'])) {
                    stock_add($pdo, (int)$it['medicine_id'], $it['batch_no'], $it['expiry_date'], $q);
                }
                $names[] = $it['name'] . ' × ' . $q;
            }
            $pdo->prepare('UPDATE sales SET returned_total = returned_total + :t WHERE id = :id')->execute([':t' => $total, ':id' => $id]);
            $pdo->prepare('UPDATE customers SET balance = balance - :t WHERE id = :c')->execute([':t' => $total, ':c' => $sale['customer_id']]);
            $pdo->commit();
            audit($pdo, 'sale_return', 'sale', $id, implode('، ', $names) . ' · ' . number_format($total, 2));
            json_out(['ok' => true, 'return_id' => $rid, 'total' => $total]);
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
                "SELECT s.id, s.created_at, s.total, s.returned_total, s.status, c.name AS customer, " . USER_DISPLAY . " AS seller,
                        (SELECT COUNT(*) FROM sale_items i WHERE i.sale_id = s.id) AS items
                 FROM sales s JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = s.seller_id
                 WHERE $where ORDER BY s.id DESC LIMIT 500"
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $sum = array_sum(array_map(fn($r) => $r['status'] === 'active' ? (float)$r['total'] - (float)$r['returned_total'] : 0, $rows));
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
