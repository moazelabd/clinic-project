<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
if (!is_admin()) { header('Location: dashboard.php'); exit; }
layout_start('التقارير', 'reports');
?>
<h1>التقارير</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="card row" style="margin-bottom:12px;align-items:flex-end">
  <label class="field">من<input class="input" type="date" id="rFrom"></label>
  <label class="field">إلى<input class="input" type="date" id="rTo"></label>
  <div class="row" style="gap:6px">
    <button class="btn btn-sm" data-range="today">النهارده</button>
    <button class="btn btn-sm" data-range="month">الشهر ده</button>
    <button class="btn btn-sm" data-range="last">الشهر اللي فات</button>
  </div>
</div>
<div class="stats">
  <div class="card stat"><div class="muted">صافي المبيعات</div><div class="v" id="sNet" style="color:var(--brand)">…</div></div>
  <div class="card stat"><div class="muted">عدد الفواتير</div><div class="v" id="sCount">…</div></div>
  <div class="card stat"><div class="muted">الخصومات</div><div class="v" id="sDisc">…</div></div>
  <div class="card stat"><div class="muted">المرتجعات</div><div class="v" id="sRet" style="color:var(--danger)">…</div></div>
  <div class="card stat"><div class="muted">المحصّل</div><div class="v" id="sPaid">…</div></div>
</div>
<div class="grid2">
  <section class="card"><div class="row" style="justify-content:space-between;align-items:center"><h2 class="sec" style="margin:0">مبيعات كل بائع</h2><a class="btn btn-sm csv" data-type="sellers" href="#">Excel</a></div><div id="tSellers" class="list"></div></section>
  <section class="card"><div class="row" style="justify-content:space-between;align-items:center"><h2 class="sec" style="margin:0">أعلى العملاء</h2><a class="btn btn-sm csv" data-type="customers" href="#">Excel</a></div><div id="tCustomers" class="list"></div></section>
  <section class="card" style="grid-column:1/-1"><div class="row" style="justify-content:space-between;align-items:center"><h2 class="sec" style="margin:0">الأصناف الأكثر مبيعاً</h2><a class="btn btn-sm csv" data-type="items" href="#">Excel</a></div><div id="tItems" class="list"></div></section>
</div>
<?php endif; ?>
<?php layout_end(['assets/js/reports.js']); ?>
