<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
if (!is_admin()) { header('Location: dashboard.php'); exit; }
layout_start('المشتريات', 'purchases');
?>
<h1>المشتريات (استلام بضاعة)</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="card" style="display:flex;flex-direction:column;gap:12px;margin-bottom:14px">
  <h2 class="sec" style="margin:0">فاتورة مشتريات جديدة</h2>
  <div class="row">
    <label class="field">المخزن اللي هتدخله البضاعة<select class="input" id="pStorage"></select></label>
    <label class="field">المورد<input class="input" id="pSupplier" list="supList" dir="auto" autocomplete="off"><datalist id="supList"></datalist></label>
    <label class="field">رقم فاتورة المورد<input class="input" id="pSupInv" dir="ltr"></label>
  </div>
  <datalist id="medList"></datalist>
  <div id="pLines" style="display:flex;flex-direction:column;gap:10px"></div>
  <button class="btn btn-sm" id="btnAddLine" style="align-self:flex-start">+ صنف</button>
  <label class="field">ملاحظة<input class="input" id="pNote" dir="auto" maxlength="255"></label>
  <div class="row" style="justify-content:space-between;align-items:center">
    <div><span class="muted">إجمالي الفاتورة</span> <b id="pTotal" style="font-size:22px;color:var(--brand)">0.00</b></div>
    <button class="btn btn-primary" id="btnSavePurchase">حفظ وإضافة للمخزن</button>
  </div>
</div>
<div class="card">
  <h2 class="sec">فواتير المشتريات</h2>
  <div id="pList" class="list"></div>
</div>
<?php endif; ?>
<?php layout_end(['assets/js/purchases.js']); ?>
