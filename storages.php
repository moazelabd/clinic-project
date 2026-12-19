<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
$isAdmin = is_admin();
layout_start('المخازن', 'storages');
?>
<h1>المخازن والبضاعة</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="stats">
  <div class="card stat"><div class="muted">قيمة البضاعة كلها (بالسعر)</div><div class="v" id="tGross">0.00</div></div>
  <div class="card stat"><div class="muted">بعد الخصومات</div><div class="v" id="tNet" style="color:var(--brand)">0.00</div></div>
  <div class="card stat"><div class="muted">فرق الخصومات</div><div class="v" id="tDiff" style="color:var(--danger)">0.00</div></div>
  <div class="card stat"><div class="muted">عدد الوحدات</div><div class="v" id="tUnits">0</div></div>
</div>

<div class="storage-cards" id="storageList"></div>
<?php if ($isAdmin): ?>
<button class="btn" id="btnAddStorage" style="margin-top:10px">+ مخزن جديد</button>
<?php endif; ?>

<div id="storageContent" style="display:none;margin-top:20px">
  <div class="row" style="align-items:center;justify-content:space-between;margin-bottom:10px">
    <h2 style="margin:0;font-size:19px" id="storageTitle"></h2>
    <div class="row" style="gap:8px">
      <?php if ($isAdmin): ?>
      <button class="btn btn-primary" id="btnAddMedicine">+ إضافة صنف</button>
      <button class="btn" id="btnDeleteStorage" style="color:var(--danger)">حذف المخزن</button>
      <?php endif; ?>
    </div>
  </div>
  <input class="input" id="searchInput" dir="auto" placeholder="ابحث باسم الدوا…" style="margin-bottom:10px">
  <div class="med-list" id="medicineGrid"></div>
</div>
<?php endif; ?>

<div class="modal-overlay" id="modalAddStorage">
  <div class="modal-box">
    <h3>مخزن جديد</h3>
    <input class="input" id="newStorageName" dir="auto" maxlength="150" placeholder="اسم المخزن">
    <div class="modal-actions">
      <button class="btn js-modal-cancel" data-modal="modalAddStorage">إلغاء</button>
      <button class="btn btn-primary" id="confirmAddStorage">إضافة</button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalMedicine">
  <div class="modal-box">
    <h3 id="medicineModalTitle">إضافة صنف</h3>
    <input type="hidden" id="medId">
    <label class="field">اسم الصنف<input class="input" id="medName" dir="auto" maxlength="200"></label>
    <div class="row">
      <label class="field">السعر<input class="input" type="number" step="0.01" min="0" inputmode="decimal" id="medPrice"></label>
      <label class="field">الخصم %<input class="input" type="number" step="0.5" min="0" max="100" inputmode="decimal" id="medDiscount"></label>
    </div>
    <div class="row">
      <label class="field">الصلاحية<input class="input" type="date" id="medExpiry"></label>
      <label class="field">التشغيلة<input class="input" id="medBatch" dir="auto" maxlength="50"></label>
    </div>
    <label class="field">الستوك
      <div class="row" style="gap:8px;flex-wrap:nowrap">
        <button type="button" class="step" id="stockPlus">+</button>
        <input class="input" type="number" min="0" id="medStock" value="0" style="text-align:center">
        <button type="button" class="step" id="stockMinus">−</button>
      </div>
    </label>
    <label class="field" id="medImageWrap">صورة (اختياري)<input type="file" id="medImage" accept="image/png,image/jpeg,image/webp,image/gif"></label>
    <div class="muted" id="medValue"></div>
    <div class="modal-actions">
      <button class="btn" id="btnDeleteMedicine" style="display:none;color:var(--danger)">حذف</button>
      <button class="btn js-modal-cancel" data-modal="modalMedicine">إلغاء</button>
      <button class="btn btn-primary" id="confirmMedicine">حفظ</button>
    </div>
  </div>
</div>
<?php layout_end(['assets/js/storages.js']); ?>
