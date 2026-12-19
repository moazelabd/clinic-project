<?php
declare(strict_types=1);
/**
 * Printable invoices (open → browser print dialog → "Save as PDF").
 *   invoice.php?ids=12               one invoice
 *   invoice.php?ids=12,13&mode=each  several invoices, one per page
 *   invoice.php?ids=12,13&mode=merge one combined invoice
 *   invoice.php?daily=2026-12-19[&seller_id=3]  daily report
 */
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/sales_helpers.php';

$gid = active_group_id();
if (!$gid) { http_response_code(400); exit('اختار جروب الأول'); }
$me = (int)$_SESSION['user_id'];
$businessName = defined('BUSINESS_NAME') ? BUSINESS_NAME : 'EBD Group';

$daily = $_GET['daily'] ?? null;
$mode = ($_GET['mode'] ?? 'each') === 'merge' ? 'merge' : 'each';

$where = 's.group_id = :g';
$params = [':g' => $gid];
if ($daily !== null) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $daily)) { http_response_code(400); exit('تاريخ غير صحيح'); }
    $where .= ' AND s.created_at >= :d AND s.created_at < DATE_ADD(:d2, INTERVAL 1 DAY)';
    $params[':d'] = $daily; $params[':d2'] = $daily;
    if (is_admin() && !empty($_GET['seller_id'])) { $where .= ' AND s.seller_id = :sel'; $params[':sel'] = (int)$_GET['seller_id']; }
} else {
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? ''))))));
    if (!$ids || count($ids) > 200) { http_response_code(400); exit('مفيش فواتير'); }
    $ph = [];
    foreach ($ids as $i => $id) { $ph[] = ":id$i"; $params[":id$i"] = $id; }
    $where .= ' AND s.id IN (' . implode(',', $ph) . ')';
}
if (!is_admin()) { $where .= ' AND s.seller_id = :me'; $params[':me'] = $me; }

$stmt = $pdo->prepare(
    "SELECT s.*, c.name AS customer, c.phone AS customer_phone, " . USER_DISPLAY . " AS seller
     FROM sales s JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = s.seller_id
     WHERE $where ORDER BY s.id"
);
$stmt->execute($params);
$sales = $stmt->fetchAll();
if (!$sales) { http_response_code(404); exit('مفيش فواتير'); }

$itemsStmt = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = :id ORDER BY id');
$retStmt = $pdo->prepare('SELECT i.name, i.batch_no, i.expiry_date, ri.qty, ri.amount, r.created_at, r.reason
                          FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.return_id JOIN sale_items i ON i.id = ri.sale_item_id
                          WHERE r.sale_id = :id ORDER BY r.id, ri.id');
foreach ($sales as &$s) {
    $itemsStmt->execute([':id' => $s['id']]); $s['items'] = $itemsStmt->fetchAll();
    $retStmt->execute([':id' => $s['id']]); $s['returns'] = $retStmt->fetchAll();
    $s['net'] = round((float)$s['total'] - (float)$s['returned_total'], 2);
}
unset($s);

function money($v): string { return number_format((float)$v, 2, '.', ''); }
function exp_batch(array $it): string {
    $e = $it['expiry_date'] ? date('d/m/Y', strtotime($it['expiry_date'])) : '';
    return '<b>' . e($e) . ' -' . ($it['batch_no'] ? '<br>' . e($it['batch_no']) : '') . '</b>';
}

function render_header(string $title, array $rows, string $businessName): void { ?>
  <div class="logo"><img src="assets/img/logo.png" alt="<?= e($businessName) ?>"></div>
  <div class="meta"><span>صفحة: 1 من : 1</span><span>تاريخ الطباعة : <?= date('d/m/Y h:i:s') ?> <?= date('A') === 'AM' ? 'ص' : 'م' ?></span></div>
  <table class="info">
    <tr><th><?= e($title) ?></th><td><b><?= $rows[0] ?></b></td><th>رقم التليفون</th><td><?= $rows[3] ?></td></tr>
    <tr><th>الاسم</th><td><?= $rows[2] ?></td><th>المندوب</th><td><?= $rows[1] ?></td></tr>
    <tr><th>التاريخ</th><td><b><?= $rows[4] ?></b></td><th>الوقت</th><td><b><?= $rows[5] ?></b></td></tr>
  </table>
<?php }

function render_items(array $items, bool $withCustomer = false): void { ?>
  <table class="items"><thead><tr><th>رقم الصنف</th><?php if ($withCustomer): ?><th>المخزن</th><?php endif; ?><th>اسم الصنف</th><th>الصلاحية / التشغيلة</th><th>الكمية</th><th>السعر</th><th>نسبة الخصم</th><th>الخصم</th><th>الإجمالي</th></tr></thead><tbody>
  <?php foreach ($items as $n => $it): ?>
    <tr><td><b><?= $n + 1 ?></b></td><?php if ($withCustomer): ?><td><?= e($it['customer']) ?></td><?php endif; ?><td class="name"><?= e($it['name']) ?></td><td><?= exp_batch($it) ?></td><td><b><?= (int)$it['qty'] ?></b></td><td><b><?= money($it['price']) ?></b></td><td><b><?= rtrim(rtrim(number_format((float)$it['discount_pct'], 2), '0'), '.') ?>%</b></td><td><b><?= money($it['discount_amount']) ?></b></td><td><b><?= money($it['line_total']) ?></b></td></tr>
  <?php endforeach; ?></tbody></table>
<?php }

function render_returns(array $returns): void { if (!$returns) return; ?>
  <table class="items"><thead><tr><th colspan="6">المرتجعات</th></tr><tr><th>التاريخ</th><th>اسم الصنف</th><th>الصلاحية / التشغيلة</th><th>الكمية</th><th>القيمة</th><th>السبب</th></tr></thead><tbody>
  <?php foreach ($returns as $r): ?>
    <tr><td><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></td><td class="name"><?= e($r['name']) ?></td><td><?= exp_batch($r) ?></td><td><b><?= (int)$r['qty'] ?></b></td><td><b><?= money($r['amount']) ?></b></td><td><?= e($r['reason'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody></table>
<?php }

function render_totals(float $total, int $count, ?float $prev, ?float $after = null): void { $after = $after ?? ($prev !== null ? $prev + $total : null); ?>
  <table class="totals"><tr><th>حساب الفاتورة</th><td><b><?= money($total) ?></b></td><th>المبلغ بالحروف</th><td colspan="3" class="words"><?= e(amount_to_arabic_words($total)) ?></td></tr>
  <tr><th>عدد الأصناف</th><td><?= $count ?></td>
  <?php if ($prev !== null): ?><th>الحساب السابق</th><td><?= money($prev) ?></td><th>إجمالي الحساب</th><td><b><?= money($after) ?></b></td><?php else: ?><td colspan="4"></td><?php endif; ?></tr></table>
<?php }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>فاتورة <?= $daily ? e($daily) : e(implode('-', array_column($sales, 'id'))) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/fonts.css">
<link rel="stylesheet" href="assets/css/invoice.css">
<link rel="icon" href="assets/img/logo.png">
</head>
<body>
<div class="toolbar no-print"><button id="btnPrint">طباعة / حفظ PDF</button><a href="invoices.php">رجوع للفواتير</a></div>
<?php if ($daily !== null): ?>
  <section class="page">
    <?php render_header('تقرير مبيعات يوم', [e(date('d/m/Y', strtotime($daily))), e(is_admin() && !empty($_GET['seller_id']) ? $sales[0]['seller'] : 'الكل'), 'كل المخازن', '-', e(date('d/m/Y', strtotime($daily))), '-'], $businessName); ?>
    <table class="items"><thead><tr><th>رقم الفاتورة</th><th>الوقت</th><th>المخزن</th><th>البائع</th><th>عدد الأصناف</th><th>الخصم</th><th>الإجمالي</th></tr></thead><tbody>
    <?php $sum = 0; $cnt = 0; foreach ($sales as $s): $off = $s['status'] !== 'active'; if (!$off) { $sum += $s['net']; $cnt += count($s['items']); } ?>
      <tr<?= $off ? ' class="void"' : '' ?>><td><?= (int)$s['id'] ?><?= $off ? '<br>ملغاة' : '' ?></td><td><?= date('h:i A', strtotime($s['created_at'])) ?></td><td class="name"><?= e($s['customer']) ?></td><td><?= e($s['seller']) ?></td><td><?= count($s['items']) ?></td><td><?= money($s['discount_total']) ?></td><td><b><?= money($s['net']) ?></b></td></tr>
    <?php endforeach; ?></tbody></table>
    <?php render_totals($sum, $cnt, null); ?>
  </section>
<?php elseif ($mode === 'merge' && count(array_filter($sales, fn($x) => $x['status'] === 'active')) > 1):
    $sales = array_values(array_filter($sales, fn($x) => $x['status'] === 'active'));
    $all = []; $sum = 0;
    $allRet = [];
    foreach ($sales as $s) { $sum += $s['net']; $allRet = array_merge($allRet, $s['returns']); foreach ($s['items'] as $it) { $it['customer'] = $s['customer']; $all[] = $it; } }
    $customers = array_unique(array_column($sales, 'customer'));
    $single = count($customers) === 1; ?>
  <section class="page">
    <?php render_header('فاتورة مجمعة رقم', [e(implode('، ', array_column($sales, 'id'))), e(implode('، ', array_unique(array_column($sales, 'seller')))), e($single ? $customers[0] : 'أكثر من مخزن'), e($single ? ($sales[0]['customer_phone'] ?? '') : '-'), e(date('d/m/Y', strtotime($sales[0]['created_at']))), '-'], $businessName); ?>
    <?php render_items($all, !$single); ?>
    <?php render_returns($allRet); ?>
    <?php // previous balance = before the first invoice; account total = real balance right after the last one
    $last = end($sales);
    render_totals($sum, count($all), $single ? (float)$sales[0]['prev_balance'] : null, $single ? (float)$last['prev_balance'] + $last['net'] : null); ?>
  </section>
<?php else: foreach ($sales as $s): ?>
  <section class="page">
    <?php if ($s['status'] !== 'active'): ?><div class="stamp">فاتورة ملغاة<?= $s['cancel_reason'] ? ' — ' . e($s['cancel_reason']) : '' ?></div><?php endif; ?>
    <?php render_header('فاتورة مبيعات رقم', [(string)(int)$s['id'], e($s['seller']), e($s['customer']), e($s['customer_phone'] ?? ''), date('d/m/Y', strtotime($s['created_at'])), date('h:i:s', strtotime($s['created_at'])) . (date('A', strtotime($s['created_at'])) === 'AM' ? ' ص' : ' م')], $businessName); ?>
    <?php render_items($s['items']); ?>
    <?php render_returns($s['returns']); ?>
    <?php render_totals($s['net'], count($s['items']), (float)$s['prev_balance']); ?>
  </section>
<?php endforeach; endif; ?>
<script src="assets/js/invoice.js"></script>
</body>
</html>
