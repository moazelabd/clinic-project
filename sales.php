<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
layout_start('الكميات المخصصة لي', 'mystock');
?>
<h1>الكميات المخصصة لي</h1>
<?php if (!active_group_id()): ?>
  <div class="card empty">لسه مش في جروب.</div>
<?php else: ?>
<div class="card" style="margin-bottom:14px">
  <h2 class="sec">الأدوية اللي معايا</h2>
  <div id="assignmentsList"></div>
</div>
<div class="card">
  <h2 class="sec">سجل اللي بعته</h2>
  <div id="salesHistory"></div>
</div>
<?php endif; ?>
<div class="modal-overlay" id="modalSell">
  <div class="modal-box">
    <h3 id="sellModalTitle">تسجيل بيع</h3>
    <input type="hidden" id="sellAssignmentId">
    <label class="field">الكمية المباعة<input class="input" type="text" autocomplete="off" inputmode="numeric" min="1" id="sellQty"></label>
    <label class="field">التفاصيل (إجباري)<textarea class="input textarea" id="sellReason" dir="auto" placeholder="مثلاً: بعت 100 علبة لصيدلية كذا"></textarea></label>
    <div class="modal-actions">
      <button class="btn js-modal-cancel" data-modal="modalSell">إلغاء</button>
      <button class="btn btn-primary" id="confirmSell">تسجيل</button>
    </div>
  </div>
</div>
<?php layout_end(['assets/js/sales.js']); ?>
