<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
layout_start('الفواتير', 'invoices');
?>
<h1>الفواتير</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="stats">
  <div class="card stat"><div class="muted">إجمالي الفترة</div><div class="v" id="stTotal" style="color:var(--brand)">0.00</div></div>
  <div class="card stat"><div class="muted">عدد الفواتير</div><div class="v" id="stCount">0</div></div>
</div>
<div class="card row" style="margin-bottom:12px">
  <label class="field">من<input class="input" type="date" id="fFrom"></label>
  <label class="field">إلى<input class="input" type="date" id="fTo"></label>
  <?php if (is_admin()): ?>
  <label class="field">البائع<select class="input" id="fSeller"><option value="">الكل</option></select></label>
  <?php endif; ?>
  <label class="field">بحث<input class="input" id="fQ" dir="auto" placeholder="رقم الفاتورة أو المخزن"></label>
</div>
<div class="row" style="margin-bottom:4px">
  <button class="btn" id="btnDaily">فاتورة اليوم كله PDF</button>
</div>
<div class="bulk" id="bulk">
  <span>تم اختيار <b id="selCount">0</b> · الإجمالي <b id="selTotal">0.00</b></span>
  <div class="row" style="gap:8px">
    <button class="btn btn-accent" id="btnMerge">دمج في فاتورة واحدة</button>
    <button class="btn" id="btnEach">طباعة كل واحدة لوحدها</button>
  </div>
</div>
<div class="card" style="padding:0;overflow-x:auto">
  <table class="inv-table">
    <thead><tr><th style="width:5%"></th><th>رقم</th><th>التاريخ</th><th>البائع</th><th>المخزن</th><th>الأصناف</th><th>الإجمالي</th><th></th></tr></thead>
    <tbody id="invBody"></tbody>
  </table>
</div>
<div class="inv-cards" id="invCards"></div>
<?php endif; ?>
<?php layout_end(['assets/js/invoices.js']); ?>
