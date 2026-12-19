<?php
declare(strict_types=1);
/** Printable purchase invoice, same layout as the company's paper invoice. */
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/sales_helpers.php';
if (!is_admin()) { http_response_code(403); exit('للأدمن بس'); }
$gid = active_group_id();
$id = (int)($_GET['id'] ?? 0);
$s = $pdo->prepare("SELECT p.*, st.name AS storage, " . USER_DISPLAY . " AS by_name FROM purchases p JOIN storages st ON st.id = p.storage_id JOIN users u ON u.id = p.created_by WHERE p.id = :id AND p.group_id = :g");
$s->execute([':id' => $id, ':g' => $gid]);
$p = $s->fetch();
if (!$p) { http_response_code(404); exit('مش موجودة'); }
$s = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id = :id ORDER BY id');
$s->execute([':id' => $id]);
$items = $s->fetchAll();
$m = fn($v) => number_format((float)$v, 2, '.', '');
$businessName = defined('BUSINESS_NAME') ? BUSINESS_NAME : 'EBD Group';
$t = strtotime($p['created_at']);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>فاتورة مشتريات <?= (int)$p['id'] ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/fonts.css">
<link rel="stylesheet" href="assets/css/invoice.css">
<link rel="icon" href="assets/img/logo.png">
</head>
<body>
<div class="toolbar no-print"><button id="btnPrint">طباعة / حفظ PDF</button><a href="purchases.php">رجوع</a></div>
<section class="page">
  <div class="logo"><img src="assets/img/logo.png" alt="<?= e($businessName) ?>"></div>
  <div class="meta"><span>صفحة: 1 من : 1</span><span>تاريخ الطباعة : <?= date('d/m/Y h:i:s') ?></span></div>
  <table class="info">
    <tr><th>فاتورة مشتريات رقم</th><td><b><?= (int)$p['id'] ?></b></td><th>المخزن</th><td><?= e($p['storage']) ?></td></tr>
    <tr><th>الاسم</th><td><?= e($p['supplier']) ?></td><th>المستلم</th><td><?= e($p['by_name']) ?></td></tr>
    <tr><th>التاريخ</th><td><b><?= date('d/m/Y', $t) ?></b></td><th>الوقت</th><td><b><?= date('h:i:s', $t) . (date('A', $t) === 'AM' ? ' ص' : ' م') ?></b></td></tr>
    <tr><th>رقم فاتورة المورد</th><td><?= e($p['supplier_invoice_no'] ?? '') ?></td><th>ملاحظة</th><td><?= e($p['note'] ?? '') ?></td></tr>
  </table>
  <table class="items"><thead><tr><th>رقم الصنف</th><th>اسم الصنف</th><th>الصلاحية / التشغيلة</th><th>الكمية</th><th>السعر</th><th>نسبة الخصم</th><th>الخصم</th><th>الإجمالي</th></tr></thead><tbody>
  <?php foreach ($items as $n => $it): $gross = $it['qty'] * $it['cost']; ?>
    <tr><td><b><?= $n + 1 ?></b></td><td class="name"><?= e($it['name']) ?></td>
        <td><b><?= $it['expiry_date'] ? e(date('d/m/Y', strtotime($it['expiry_date']))) : '' ?> -<?= $it['batch_no'] ? '<br>' . e($it['batch_no']) : '' ?></b></td>
        <td><b><?= (int)$it['qty'] ?></b></td><td><b><?= $m($it['cost']) ?></b></td><td><b><?= rtrim(rtrim(number_format((float)$it['discount_pct'], 2), '0'), '.') ?>%</b></td>
        <td><b><?= $m($gross - $it['line_total']) ?></b></td><td><b><?= $m($it['line_total']) ?></b></td></tr>
  <?php endforeach; ?></tbody></table>
  <table class="totals">
    <tr><th>حساب الفاتورة</th><td><b><?= $m($p['total']) ?></b></td><th>المبلغ بالحروف</th><td colspan="3" class="words"><?= e(amount_to_arabic_words((float)$p['total'])) ?></td></tr>
    <tr><th>عدد الأصناف</th><td><?= count($items) ?></td><td colspan="4"></td></tr>
  </table>
</section>
<script src="assets/js/invoice.js"></script>
</body>
</html>
