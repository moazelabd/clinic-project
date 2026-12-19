<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
if (!is_admin()) { header('Location: sales.php'); exit; }
layout_start('الفريق والتخصيص', 'team');
?>
<h1>الفريق والتخصيص</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div class="card" style="margin-bottom:14px;display:flex;flex-direction:column;gap:10px">
  <h2 class="sec">تخصيص دواء لعضو في الفريق</h2>
  <div class="row">
    <label class="field">العضو<select class="input" id="selectUser"></select></label>
    <label class="field">الدواء<select class="input" id="selectMedicine"></select></label>
    <label class="field" style="flex:0 1 140px">الكمية<input class="input" type="text" autocomplete="off" inputmode="numeric" min="1" id="assignQty"></label>
  </div>
  <button class="btn btn-primary" id="btnAssign">تخصيص</button>
</div>
<div class="card" style="margin-bottom:14px">
  <h2 class="sec">التخصيصات في الجروب ده</h2>
  <div id="assignmentsList"></div>
</div>
<div class="card">
  <h2 class="sec">سجل بيع الفريق</h2>
  <div id="salesHistory"></div>
</div>
<?php endif; ?>
<?php layout_end(['assets/js/team.js']); ?>
