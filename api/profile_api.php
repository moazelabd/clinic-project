<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

$action = $_REQUEST['action'] ?? '';
$me = (int)$_SESSION['user_id'];

try {
    switch ($action) {
        case 'get': {
            $stmt = $pdo->prepare('SELECT username, full_name, phone, role FROM users WHERE id = :id');
            $stmt->execute([':id' => $me]);
            json_out(['ok' => true, 'profile' => $stmt->fetch()]);
        }

        case 'update': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $name = clean_text($_POST['full_name'] ?? null, 150);
            $phone = clean_text(ar_normalize((string)($_POST['phone'] ?? '')), 30);
            if ($phone !== null && !preg_match('/^[0-9+\-\s()]{5,30}$/', $phone)) {
                json_out(['ok' => false, 'error' => 'رقم التليفون مش صحيح'], 400);
            }
            $stmt = $pdo->prepare('UPDATE users SET full_name = :n, phone = :p WHERE id = :id');
            $stmt->execute([':n' => $name, ':p' => $phone, ':id' => $me]);
            $_SESSION['full_name'] = $name;
            json_out(['ok' => true]);
        }

        case 'password': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $current = (string)($_POST['current'] ?? '');
            $new = (string)($_POST['new'] ?? '');
            if (mb_strlen($new) < 8) json_out(['ok' => false, 'error' => 'كلمة السر الجديدة لازم 8 حروف على الأقل'], 400);
            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
            $stmt->execute([':id' => $me]);
            if (!password_verify($current, (string)$stmt->fetchColumn())) {
                json_out(['ok' => false, 'error' => 'كلمة السر الحالية غلط'], 400);
            }
            $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
                ->execute([':h' => password_hash($new, PASSWORD_DEFAULT), ':id' => $me]);
            session_regenerate_id(true);
            json_out(['ok' => true]);
        }

        default:
            json_out(['ok' => false, 'error' => 'إجراء غير معروف'], 400);
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
