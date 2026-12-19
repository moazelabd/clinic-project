<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
layout_start('بيع جديد', 'sell', ['user-id' => (string)(int)$_SESSION['user_id']]);
?>
<h1>بيع جديد</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="sell">
  <div class="sell-items">
    <div class="card row">
      <label class="field">المخزن (العميل)
        <input class="input" id="customerInput" dir="auto" list="customerList" placeholder="اختار مخزن أو اكتب اسم جديد" autocomplete="off">
        <datalist id="customerList"></datalist>
        <span class="muted" id="customerHint"></span>
      </label>
      <?php if (is_admin()): ?>
      <label class="field">البائع
        <select class="input" id="sellerSelect"><option value="">أنا</option></select>
      </label>
      <?php endif; ?>
    </div>
    <div class="search-wrap">
      <label class="field">ابحث عن صنف
        <input class="input" id="medSearch" dir="auto" placeholder="اكتب اسم الدوا…" autocomplete="off">
      </label>
      <div class="results" id="results" hidden></div>
    </div>
    <div id="cart"><div class="empty">لسه مفيش أصناف</div></div>
  </div>

  <aside class="card summary">
    <h2 style="margin:0;font-size:17px">ملخص الفاتورة</h2>
    <div class="line"><span>عدد الأصناف</span><span id="sCount">0</span></div>
    <div class="line"><span>قبل الخصم</span><span id="sSub">0.00</span></div>
    <div class="line"><span>الخصم</span><span id="sDisc">0.00</span></div>
    <div class="line"><span>الحساب السابق</span><span id="sPrev">0.00</span></div>
    <div class="grand"><span>إجمالي الفاتورة</span><b id="sTotal">0.00</b></div>
    <div class="line"><span>إجمالي الحساب بعدها</span><span id="sAfter">0.00</span></div>
    <button class="btn btn-primary" id="btnSavePrint">حفظ وطباعة PDF</button>
    <button class="btn btn-secondary" id="btnSave">حفظ بدون طباعة</button>
  </aside>
</div>
<?php endif; ?>
<?php layout_end(['assets/js/sell.js']); ?>
