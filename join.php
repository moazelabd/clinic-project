<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>الانضمام لجروب</title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= e($token) ?>">
<link rel="stylesheet" href="assets/css/fonts.css">
<link rel="stylesheet" href="assets/css/app.css">
<?php include __DIR__ . '/includes/pwa_head.php'; ?>
</head>
<body class="auth">
  <div class="card auth-card" style="max-width:420px;width:100%">
    <div class="brand-logo"><img src="assets/img/logo.png" alt="EBD Group"></div>
    <h2 style="text-align:center">الانضمام لجروب</h2>
    <div id="joinContent" class="muted">جاري التحميل…</div>
    <a href="logout.php" class="muted" style="text-align:center">خروج</a>
  </div>
  <script src="assets/js/app.js"></script>
  <script src="assets/js/join.js"></script>
</body>
</html>
