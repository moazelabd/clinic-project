<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

$gid = require_active_group_or_die();
$me = (int)$_SESSION['user_id'];
// regular users see only their own sales figures
$sellerCond = is_admin() ? '' : ' AND seller_id = ' . $me;

try {
    $q = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s; })();

    $today = $q("SELECT COUNT(*) c, COALESCE(SUM(total - returned_total),0) t FROM sales WHERE group_id = :g AND status = 'active' AND created_at >= CURDATE()$sellerCond", [':g' => $gid])->fetch();
    $month = $q("SELECT COALESCE(SUM(total - returned_total),0) FROM sales WHERE group_id = :g AND status = 'active' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')$sellerCond", [':g' => $gid])->fetchColumn();
    $stock = $q('SELECT COALESCE(SUM(m.stock * m.price * (100 - m.discount_pct) / 100),0) FROM medicines m JOIN storages s ON s.id = m.storage_id WHERE s.group_id = :g', [':g' => $gid])->fetchColumn();
    $debt = $q('SELECT COALESCE(SUM(balance),0) FROM customers WHERE group_id = :g', [':g' => $gid])->fetchColumn();
    $low = $q('SELECT m.name, m.stock, s.name storage FROM medicines m JOIN storages s ON s.id = m.storage_id WHERE s.group_id = :g AND m.stock < 10 ORDER BY m.stock LIMIT 6', [':g' => $gid])->fetchAll();
    $exp = $q('SELECT m.name, b.expiry_date, b.qty AS stock, b.batch_no FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id JOIN storages s ON s.id = m.storage_id WHERE s.group_id = :g AND b.qty > 0 AND b.expiry_date >= CURDATE() AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 MONTH) ORDER BY b.expiry_date LIMIT 8', [':g' => $gid])->fetchAll();
    $expired = $q('SELECT m.name, b.expiry_date, b.qty AS stock, b.batch_no FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id JOIN storages s ON s.id = m.storage_id WHERE s.group_id = :g AND b.qty > 0 AND b.expiry_date < CURDATE() ORDER BY b.expiry_date LIMIT 8', [':g' => $gid])->fetchAll();
    $debts = $q('SELECT name, balance FROM customers WHERE group_id = :g AND balance > 0 ORDER BY balance DESC LIMIT 6', [':g' => $gid])->fetchAll();
    $last = $q("SELECT s.id, s.total, s.created_at, c.name customer FROM sales s JOIN customers c ON c.id = s.customer_id WHERE s.group_id = :g AND s.status = 'active'" . str_replace('seller_id', 's.seller_id', $sellerCond) . ' ORDER BY s.id DESC LIMIT 6', [':g' => $gid])->fetchAll();

    $lastBackup = null;
    if (is_admin()) { try { $lastBackup = $pdo->query("SELECT value FROM app_settings WHERE name = 'last_backup'")->fetchColumn() ?: null; } catch (Throwable $e) {} }
    json_out(['ok' => true, 'last_backup' => $lastBackup, 'is_admin' => is_admin(), 'today' => (float)$today['t'], 'today_count' => (int)$today['c'], 'month' => (float)$month,
        'stock_value' => round((float)$stock, 2), 'debt' => (float)$debt, 'low' => $low, 'expiring' => $exp, 'expired' => $expired, 'debts' => $debts, 'last' => $last]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
