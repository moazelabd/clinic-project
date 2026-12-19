<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/layout.php';
layout_start('الرئيسية', 'home');
?>
<div class="row" style="align-items:center;justify-content:space-between;margin-bottom:14px">
  <h1 style="margin:0">أهلاً، <?= e(display_name()) ?></h1>
  <a class="btn btn-primary" href="sell.php" style="text-decoration:none">+ بيع جديد</a>
</div>
<?php if (!active_group_id()): ?>
  <div class="card empty">اختار جروب الأول من <a href="groups.php">صفحة الجروبات</a>.</div>
<?php else: ?>
<div id="backupWarn" class="alert" style="display:none;margin-bottom:14px;display:none"></div>
<div class="stats">
  <div class="card stat"><div class="muted">مبيعات النهارده</div><div class="v" id="dToday" style="color:var(--brand)">…</div><div class="muted" id="dTodayCount"></div></div>
  <div class="card stat"><div class="muted">مبيعات الشهر</div><div class="v" id="dMonth">…</div></div>
  <div class="card stat"><div class="muted">قيمة البضاعة (بعد الخصم)</div><div class="v" id="dStock">…</div></div>
  <div class="card stat"><div class="muted">إجمالي المديونيات</div><div class="v" id="dDebt" style="color:var(--warn)">…</div></div>
</div>
<div class="grid2">
  <section class="card">
    <h2 class="sec">أصناف ستوكها قليل</h2>
    <div id="dLow" class="list"></div>
  </section>
  <section class="card">
    <h2 class="sec" style="color:var(--danger)">منتهية الصلاحية</h2>
    <div id="dExpired" class="list"></div>
  </section>
  <section class="card">
    <h2 class="sec">صلاحيتها قربت تخلص (3 شهور)</h2>
    <div id="dExp" class="list"></div>
  </section>
  <section class="card">
    <h2 class="sec">أعلى مديونيات</h2>
    <div id="dDebts" class="list"></div>
  </section>
  <section class="card">
    <h2 class="sec">آخر الفواتير</h2>
    <div id="dLast" class="list"></div>
  </section>
</div>
<?php endif; ?>
<div class="mobile-only card" style="margin-top:14px;display:flex;flex-direction:column;gap:4px">
  <a class="li" href="<?= is_admin() ? 'team.php' : 'sales.php' ?>"><?= is_admin() ? 'الفريق والتخصيص' : 'الكميات المخصصة لي' ?> <span>←</span></a>
  <a class="li" href="doctors.php">الدكاترة <span>←</span></a>
  <?php if (is_admin()): foreach (['purchases.php' => 'المشتريات', 'transfers.php' => 'التحويل بين المخازن', 'reports.php' => 'التقارير', 'users.php' => 'المستخدمين', 'audit.php' => 'سجل العمليات', 'backup.php' => 'نسخة احتياطية'] as $h => $l): ?>
  <a class="li" href="<?= $h ?>"><?= $l ?> <span>←</span></a>
  <?php endforeach; endif; ?>
  <a class="li" href="profile.php">البروفايل <span>←</span></a>
  <?php if (is_admin()): ?><a class="li" href="groups.php">الجروبات والأعضاء <span>←</span></a><?php endif; ?>
  <a class="li" href="logout.php" style="color:var(--danger)">تسجيل الخروج <span>←</span></a>
</div>
<?php layout_end(['assets/js/dashboard.js']); ?>
