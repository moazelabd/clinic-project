<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
layout_start('البروفايل', 'profile');
?>
<h1>البروفايل</h1>
<div class="grid2">
  <section class="card" style="display:flex;flex-direction:column;gap:12px">
    <h2 class="sec">بياناتي</h2>
    <label class="field">اسم الدخول<input class="input" id="pUsername" disabled dir="auto"></label>
    <label class="field">الاسم اللي بيظهر على الفواتير<input class="input" id="pName" maxlength="150" placeholder="مثلاً: محمد أحمد" dir="auto"></label>
    <label class="field">رقم التليفون<input class="input" id="pPhone" maxlength="30" inputmode="tel" dir="ltr" style="text-align:right"></label>
    <button class="btn btn-primary" id="btnSaveProfile">حفظ</button>
  </section>
  <section class="card" style="display:flex;flex-direction:column;gap:12px">
    <h2 class="sec">تغيير كلمة السر</h2>
    <label class="field">كلمة السر الحالية<input class="input" type="password" id="pCurrent" autocomplete="current-password"></label>
    <label class="field">كلمة السر الجديدة (8 حروف على الأقل)<input class="input" type="password" id="pNew" autocomplete="new-password"></label>
    <label class="field">تأكيد كلمة السر الجديدة<input class="input" type="password" id="pNew2" autocomplete="new-password"></label>
    <button class="btn" id="btnPassword">تغيير كلمة السر</button>
  </section>
</div>
<?php layout_end(['assets/js/profile.js']); ?>
