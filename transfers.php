<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
if (!is_admin()) { header('Location: dashboard.php'); exit; }
layout_start('التحويل بين المخازن', 'transfers');
?>
<h1>التحويل بين المخازن</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="card" style="display:flex;flex-direction:column;gap:12px;margin-bottom:14px">
  <div class="row">
    <label class="field">من مخزن<select class="input" id="tFrom"></select></label>
    <label class="field">إلى مخزن<select class="input" id="tTo"></select></label>
  </div>
  <div class="muted">الكمية بتتنقل بتشغيلتها وصلاحيتها، والأقدم صلاحية بيتنقل الأول. لو الصنف مش موجود في المخزن التاني هيتعمل بنفس الاسم والسعر.</div>
  <div id="tLines" style="display:flex;flex-direction:column;gap:8px"></div>
  <button class="btn btn-sm" id="btnAddT" style="align-self:flex-start">+ صنف</button>
  <label class="field">ملاحظة<input class="input" id="tNote" dir="auto" maxlength="255"></label>
  <button class="btn btn-primary" id="btnTransfer">تحويل</button>
</div>
<div class="card">
  <h2 class="sec">سجل التحويلات</h2>
  <div id="tList" class="list"></div>
</div>
<?php endif; ?>
<?php layout_end(['assets/js/transfers.js']); ?>
