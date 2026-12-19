<?php
declare(strict_types=1);
/** Shared responsive shell: sidebar on desktop, bottom tab bar on phones. */
/** Profile name if set, else the login name. */
function display_name(): string
{
    $n = $_SESSION['full_name'] ?? '';
    return $n !== '' && $n !== null ? (string)$n : (string)($_SESSION['username'] ?? '');
}

function layout_start(string $title, string $active, array $extraMeta = []): void
{
    $nav = [
        'home'      => ['dashboard.php', 'الرئيسية'],
        'sell'      => ['sell.php', 'بيع جديد'],
        'invoices'  => ['invoices.php', 'الفواتير'],
        'customers' => ['customers.php', 'العملاء والمديونيات'],
        'storages'  => ['storages.php', 'المخازن'],
        'doctors'   => ['doctors.php', 'الدكاترة'],
    ];
    $nav[is_admin() ? 'team' : 'mystock'] = is_admin() ? ['team.php', 'الفريق والتخصيص'] : ['sales.php', 'الكميات المخصصة لي'];
    if (is_admin()) $nav['groups'] = ['groups.php', 'الجروبات'];
    $nav['profile'] = ['profile.php', 'البروفايل'];
    ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title><?= e($title) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="is-admin" content="<?= is_admin() ? '1' : '0' ?>">
<?php foreach ($extraMeta as $k => $v): ?><meta name="<?= e($k) ?>" content="<?= e($v) ?>">
<?php endforeach; ?>
<link rel="stylesheet" href="assets/css/fonts.css">
<link rel="stylesheet" href="assets/css/app.css">
<link rel="icon" href="assets/img/logo.png">
</head>
<body>
<div class="shell">
  <header class="mtop"><img src="assets/img/logo.png" alt="EBD Group"><a href="profile.php"><?= e(display_name()) ?></a></header>
  <nav class="side">
    <div class="side-brand brand-logo"><img src="assets/img/logo.png" alt="<?= e(defined('BUSINESS_NAME') ? BUSINESS_NAME : 'EBD Group') ?>"></div>
    <?php foreach ($nav as $key => [$href, $label]): ?>
      <a href="<?= $href ?>" class="<?= $key === $active ? 'on' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <div class="side-user"><a href="profile.php" style="color:#fff"><?= e(display_name()) ?></a><br><small><?= is_admin() ? 'أدمن' : 'بائع' ?></small> · <a href="logout.php">خروج</a></div>
  </nav>
  <main class="main">
<?php
}

function layout_end(array $scripts = []): void
{
    $tabs = [['dashboard.php', 'الرئيسية'], ['sell.php', 'بيع'], ['invoices.php', 'الفواتير'], ['customers.php', 'العملاء'], ['storages.php', 'المخازن']];
    ?>
  </main>
</div>
<nav class="tabs">
  <?php foreach ($tabs as [$href, $label]): ?><a href="<?= $href ?>" class="<?= basename($_SERVER['SCRIPT_NAME']) === $href ? 'on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
</nav>
<script src="assets/js/app.js"></script>
<?php foreach ($scripts as $s): ?><script src="<?= e($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
