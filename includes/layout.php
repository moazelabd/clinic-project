<?php
declare(strict_types=1);
/** Shared responsive shell: sidebar on desktop, bottom tab bar on phones. */
/** Profile name if set, else the login name. */
function display_name(): string
{
    $n = $_SESSION['full_name'] ?? '';
    return $n !== '' && $n !== null ? (string)$n : (string)($_SESSION['username'] ?? '');
}

/** Navigation grouped by section, filtered by role. */
function nav_groups(): array
{
    $g = [
        'البيع' => [
            'home'      => ['dashboard.php', 'الرئيسية'],
            'sell'      => ['sell.php', 'بيع جديد'],
            'invoices'  => ['invoices.php', 'الفواتير'],
            'customers' => ['customers.php', 'العملاء والمديونيات'],
        ],
        'المخزون' => [
            'storages' => ['storages.php', 'المخازن'],
        ],
        'الفريق' => [
            'doctors' => ['doctors.php', 'الدكاترة'],
        ],
    ];
    if (is_admin()) {
        $g['المخزون']['purchases'] = ['purchases.php', 'المشتريات'];
        $g['المخزون']['transfers'] = ['transfers.php', 'التحويل بين المخازن'];
        $g['الفريق'] = ['team' => ['team.php', 'الفريق والتخصيص']] + $g['الفريق'];
        $g['الإدارة'] = [
            'reports' => ['reports.php', 'التقارير'],
            'users'   => ['users.php', 'المستخدمين'],
            'groups'  => ['groups.php', 'الجروبات'],
            'audit'   => ['audit.php', 'سجل العمليات'],
            'backup'  => ['backup.php', 'نسخة احتياطية'],
        ];
    } else {
        $g['المخزون']['mystock'] = ['sales.php', 'الكميات المخصصة لي'];
    }
    return $g;
}

function layout_start(string $title, string $active, array $extraMeta = []): void
{
    $GLOBALS['NAV_GROUPS'] = nav_groups();
    $groups = $GLOBALS['NAV_GROUPS'];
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
<link rel="stylesheet" href="assets/css/app.css?v=<?= @filemtime(__DIR__.'/../assets/css/app.css') ?>">
<?php include __DIR__ . '/pwa_head.php'; ?>
<link rel="icon" href="assets/img/logo.png">
</head>
<body>
<div class="shell">
  <header class="mtop"><img src="assets/img/logo.png" alt="EBD Group"><a href="profile.php"><?= e(display_name()) ?></a></header>
  <nav class="side">
    <div class="side-brand brand-logo"><img src="assets/img/logo.png" alt="<?= e(defined('BUSINESS_NAME') ? BUSINESS_NAME : 'EBD Group') ?>"></div>
    <?php foreach ($groups as $gTitle => $items): $isOpen = array_key_exists($active, $items); ?>
      <div class="side-grp<?= $isOpen ? ' open' : '' ?>">
        <div class="side-sec" role="button" tabindex="0" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>"><?= e($gTitle) ?><span class="side-arw">‹</span></div>
        <div class="side-items">
        <?php foreach ($items as $key => [$href, $label]): ?>
          <a href="<?= $href ?>" class="<?= $key === $active ? 'on' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <div class="side-user"><a href="profile.php" style="color:#fff"><?= e(display_name()) ?></a><br><small><?= is_admin() ? 'أدمن' : 'بائع' ?></small> · <a href="logout.php">خروج</a></div>
  </nav>
  <main class="main">
<?php
}

function layout_end(array $scripts = []): void
{
    $tabs = [['dashboard.php', 'الرئيسية'], ['sell.php', 'بيع'], ['invoices.php', 'الفواتير'], ['customers.php', 'العملاء']];
    $groups = $GLOBALS['NAV_GROUPS'] ?? nav_groups();
    $cur = basename($_SERVER['SCRIPT_NAME']);
    $inTabs = in_array($cur, array_column($tabs, 0), true);
    ?>
  </main>
</div>
<nav class="tabs">
  <?php foreach ($tabs as [$href, $label]): ?><a href="<?= $href ?>" class="<?= basename($_SERVER['SCRIPT_NAME']) === $href ? 'on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?><a href="#more" class="<?= $inTabs ? '' : 'on' ?>">المزيد</a>
</nav>
<div id="more" class="more-sheet">
  <a href="#" class="more-bg" aria-label="إغلاق"></a>
  <div class="more-box">
    <div class="more-head"><b>كل الصفحات</b><a href="#" class="more-x">✕</a></div>
    <?php foreach ($groups as $gTitle => $items): ?>
      <div class="more-sec"><?= e($gTitle) ?></div>
      <div class="more-grid">
      <?php foreach ($items as [$href, $label]): ?><a href="<?= $href ?>" class="<?= $cur === $href ? 'on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <div class="more-sec">الحساب</div>
    <div class="more-grid"><a href="profile.php" class="<?= $cur === 'profile.php' ? 'on' : '' ?>">البروفايل</a><a href="logout.php">خروج</a></div>
  </div>
</div>
<script src="assets/js/app.js?v=<?= @filemtime(__DIR__.'/../assets/js/app.js') ?>"></script>
<?php foreach ($scripts as $s): ?><script src="<?= e($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
