<?php
declare(strict_types=1);
/** Admin reports for a date range. ?from=&to=[&format=csv&type=sellers|items|customers] */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sales_helpers.php';
require_admin_or_die();

try {
    $gid = require_active_group_or_die();
    $from = $_GET['from'] ?? date('Y-m-01');
    $to = $_GET['to'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) json_out(['ok' => false, 'error' => 'تاريخ غير صحيح'], 400);
    $p = [':g' => $gid, ':f' => $from, ':t' => $to];
    $range = "s.group_id = :g AND s.status = 'active' AND s.created_at >= :f AND s.created_at < DATE_ADD(:t, INTERVAL 1 DAY)";
    $q = function (string $sql) use ($pdo, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s; };

    $summary = $q("SELECT COUNT(*) invoices, COALESCE(SUM(s.total),0) gross_total, COALESCE(SUM(s.discount_total),0) discounts,
                          COALESCE(SUM(s.returned_total),0) returns, COALESCE(SUM(s.total - s.returned_total),0) net
                   FROM sales s WHERE $range")->fetch();
    $paid = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM customer_payments WHERE group_id = :g AND created_at >= :f AND created_at < DATE_ADD(:t, INTERVAL 1 DAY)');
    $paid->execute($p);
    $summary['collected'] = (float)$paid->fetchColumn();

    $sellers = $q("SELECT " . USER_DISPLAY . " AS name, COUNT(*) invoices, SUM(s.total - s.returned_total) net
                   FROM sales s JOIN users u ON u.id = s.seller_id WHERE $range GROUP BY s.seller_id, name ORDER BY net DESC")->fetchAll();
    $items = $q("SELECT i.name, SUM(i.qty - i.returned_qty) qty,
                        SUM(i.line_total * (i.qty - i.returned_qty) / i.qty) net
                 FROM sale_items i JOIN sales s ON s.id = i.sale_id WHERE $range GROUP BY i.name HAVING qty > 0 ORDER BY net DESC LIMIT 100")->fetchAll();
    $customers = $q("SELECT c.name, COUNT(*) invoices, SUM(s.total - s.returned_total) net, MAX(c.balance) balance
                     FROM sales s JOIN customers c ON c.id = s.customer_id WHERE $range GROUP BY c.id, c.name ORDER BY net DESC LIMIT 100")->fetchAll();

    if (($_GET['format'] ?? '') === 'csv') {
        $type = $_GET['type'] ?? 'items';
        [$rows, $head, $cols] = match ($type) {
            'sellers' => [$sellers, ['البائع', 'عدد الفواتير', 'صافي المبيعات'], ['name', 'invoices', 'net']],
            'customers' => [$customers, ['العميل', 'عدد الفواتير', 'صافي المبيعات', 'المديونية الحالية'], ['name', 'invoices', 'net', 'balance']],
            default => [$items, ['الصنف', 'الكمية', 'صافي المبيعات'], ['name', 'qty', 'net']],
        };
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="report-' . $type . '-' . $from . '-' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads Arabic correctly
        fputcsv($out, $head);
        foreach ($rows as $r) {
            fputcsv($out, array_map(fn($c) => is_numeric($r[$c]) && $c !== 'name' ? round((float)$r[$c], 2) : $r[$c], $cols));
        }
        exit;
    }
    json_out(['ok' => true, 'summary' => $summary, 'sellers' => $sellers, 'items' => $items, 'customers' => $customers]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
