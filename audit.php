<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
if (!is_admin()) { header('Location: dashboard.php'); exit; }
layout_start('سجل العمليات', 'audit');
?>
<h1>سجل العمليات</h1>
<div class="card row" style="margin-bottom:12px">
  <label class="field">من<input class="input" type="date" id="aFrom"></label>
  <label class="field">إلى<input class="input" type="date" id="aTo"></label>
  <label class="field">بحث<input class="input" id="aQ" dir="auto" placeholder="اسم، صنف، رقم فاتورة…"></label>
</div>
<div class="card"><div id="aList" class="list"></div></div>
<?php layout_end(['assets/js/audit.js']); ?>
