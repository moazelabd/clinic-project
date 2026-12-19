<?php
declare(strict_types=1);
/** Printable customer account statement: statement.php?id=5[&from=2026-12-01&to=2026-12-31] */
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ledger.php';
require_once __DIR__ . '/includes/sales_helpers.php';

$gid = active_group_id();
$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT id, name, phone, balance FROM customers WHERE id = :id AND group_id = :g');
$stmt->execute([':id' => $id, ':g' => $gid]);
$c = $stmt->fetch();
if (!$c) { http_response_code(404); exit('العميل مش موجود'); }
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : null;
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : null;

$all = customer_ledger($pdo, $id);
$opening = 0.0; $rows = [];
foreach ($all as $r) {
    $d = substr($r['created_at'], 0, 10);
    if ($from && $d < $from) { $opening = $r['balance']; continue; }
    if ($to && $d > $to) continue;
    $rows[] = $r;
}
$debit = array_sum(array_column($rows, 'debit'));
$credit = array_sum(array_column($rows, 'credit'));
$closing = $rows ? end($rows)['balance'] : $opening;
$businessName = defined('BUSINESS_NAME') ? BUSINESS_NAME : 'EBD Group';
$m = fn($v) => number_format((float)$v, 2, '.', '');
$labels = ['sale' => 'فاتورة مبيعات', 'return' => 'مرتجع من فاتورة', 'payment' => 'دفعة / تحصيل'];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>كشف حساب <?= e($c['name']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/fonts.css">
<link rel="stylesheet" href="assets/css/invoice.css">
<link rel="icon" href="assets/img/logo.png">
</head>
<body>
<div class="toolbar no-print"><button id="btnPrint">طباعة / حفظ PDF</button><a href="customers.php">رجوع</a></div>
<section class="page">
  <div class="logo"><img src="assets/img/logo.png" alt="<?= e($businessName) ?>"></div>
  <div class="meta"><span>كشف حساب عميل</span><span>تاريخ الطباعة : <?= date('d/m/Y h:i A') ?></span></div>
  <table class="info">
    <tr><th>الاسم</th><td><b><?= e($c['name']) ?></b></td><th>رقم التليفون</th><td><?= e($c['phone'] ?? '') ?></td></tr>
    <tr><th>من</th><td><?= $from ? e(date('d/m/Y', strtotime($from))) : 'البداية' ?></td><th>إلى</th><td><?= $to ? e(date('d/m/Y', strtotime($to))) : 'النهارده' ?></td></tr>
  </table>
  <table class="items">
    <thead><tr><th>التاريخ</th><th>البيان</th><th>رقم</th><th>مدين (عليه)</th><th>دائن (له)</th><th>الرصيد</th></tr></thead>
    <tbody>
      <tr><td></td><td class="name">رصيد أول المدة</td><td></td><td></td><td></td><td><b><?= $m($opening) ?></b></td></tr>
      <?php foreach ($rows as $r): ?>
      <tr><td><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></td>
          <td class="name"><?= e($labels[$r['kind']]) ?><?= $r['note'] ? ' — ' . e($r['note']) : '' ?></td>
          <td><?= (int)$r['ref'] ?></td>
          <td><?= $r['debit'] ? $m($r['debit']) : '' ?></td>
          <td><?= $r['credit'] ? $m($r['credit']) : '' ?></td>
          <td><b><?= $m($r['balance']) ?></b></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <table class="totals">
    <tr><th>إجمالي المدين</th><td><b><?= $m($debit) ?></b></td><th>إجمالي الدائن</th><td><b><?= $m($credit) ?></b></td><th>الرصيد المستحق</th><td><b><?= $m($closing) ?></b></td></tr>
    <tr><th>الرصيد بالحروف</th><td colspan="5" class="words"><?= e(amount_to_arabic_words(abs((float)$closing))) ?></td></tr>
  </table>
</section>
<script src="assets/js/invoice.js"></script>
</body>
</html>
