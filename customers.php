<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
layout_start('العملاء والمديونيات', 'customers');
?>
<h1>العملاء والمديونيات</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="stats">
  <div class="card stat"><div class="muted">إجمالي المديونيات</div><div class="v" id="cTotal" style="color:var(--warn)">0.00</div></div>
  <div class="card stat"><div class="muted">عدد العملاء</div><div class="v" id="cCount">0</div></div>
</div>
<div class="md" id="md">
  <aside class="md-list card">
    <input class="input" id="cSearch" placeholder="ابحث باسم المخزن…" dir="auto">
    <div class="sidebar-list" id="cList"></div>
  </aside>
  <section class="md-detail">
    <div id="cNone" class="card empty">اختار عميل من القايمة</div>
    <div id="cDetail" class="doctor-detail" style="display:none">
      <button class="btn md-back" id="btnBack">→ رجوع للقايمة</button>
      <div class="card">
        <div class="row" style="justify-content:space-between;align-items:center">
          <div><div class="doctor-name" id="cName"></div><div class="muted" id="cPhone"></div></div>
          <div style="text-align:left"><div class="muted">المديونية الحالية</div><div class="v" id="cBalance" style="font-size:24px;font-weight:800;color:var(--warn)"></div></div>
        </div>
      </div>
      <div class="card" style="display:flex;flex-direction:column;gap:10px">
        <h2 class="sec">تسجيل دفعة (تحصيل)</h2>
        <div class="row">
          <label class="field">المبلغ<input class="input" id="payAmount" type="text" autocomplete="off" inputmode="decimal" step="0.01" min="0"></label>
          <label class="field">ملاحظة (اختياري)<input class="input" id="payNote" maxlength="255" dir="auto" placeholder="مثلاً: كاش / تحويل"></label>
        </div>
        <button class="btn btn-primary" id="btnPay">تسجيل الدفعة</button>
      </div>
      <div class="card">
        <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:8px"><h2 class="sec" style="margin:0">كشف الحساب</h2><a class="btn btn-sm" id="btnStatement" href="#" target="_blank" style="text-decoration:none">كشف حساب PDF</a></div>
        <div id="cEntries" class="list"></div>
      </div>
    </div>
  </section>
</div>
<?php endif; ?>
<?php layout_end(['assets/js/customers.js']); ?>
