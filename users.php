<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
if (!is_admin()) { header('Location: dashboard.php'); exit; }
layout_start('المستخدمين', 'users');
?>
<h1>المستخدمين</h1>
<div class="card" style="margin-bottom:14px;display:flex;flex-direction:column;gap:10px">
  <h2 class="sec">مستخدم جديد</h2>
  <div class="row">
    <label class="field">اسم الدخول<input class="input" id="nUser" dir="auto" autocomplete="off" autocapitalize="none"></label>
    <label class="field">الاسم على الفواتير<input class="input" id="nName" dir="auto"></label>
    <label class="field">كلمة السر (8 حروف على الأقل)<input class="input" id="nPass" type="text" autocomplete="new-password" dir="ltr"></label>
  </div>
  <div class="row">
    <label class="field">الصلاحية<select class="input" id="nRole"><option value="user">بائع / عضو فريق</option><option value="admin">أدمن</option></select></label>
    <label class="field">الجروب<select class="input" id="nGroup"></select></label>
  </div>
  <button class="btn btn-primary" id="btnCreate">إضافة المستخدم</button>
</div>
<div class="card">
  <h2 class="sec">كل المستخدمين</h2>
  <div id="usersList"></div>
</div>
<?php layout_end(['assets/js/users.js']); ?>
