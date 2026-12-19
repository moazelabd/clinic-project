<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
if (!is_admin()) { header('Location: dashboard.php'); exit; }
layout_start('الجروبات', 'groups');
?>
<h1>الجروبات والأعضاء</h1>
<div class="card" style="margin-bottom:14px">
  <h2 class="sec">جروب جديد</h2>
  <div class="row"><input class="input" id="newGroupName" dir="auto" placeholder="اسم الجروب" style="flex:1 1 200px"><button class="btn btn-primary" id="btnCreateGroup">إضافة</button></div>
</div>
<div class="card" style="margin-bottom:14px">
  <h2 class="sec">كل الجروبات</h2>
  <p class="muted" style="margin-top:0">الجروب اللي "شغّال عليه" هو اللي بياناته بتظهر في البيع والمخازن والدكاترة.</p>
  <div id="groupsList"></div>
</div>
<div class="card">
  <h2 class="sec">طلبات انضمام معلّقة</h2>
  <div id="pendingList"></div>
</div>
<?php layout_end(['assets/js/groups.js']); ?>
