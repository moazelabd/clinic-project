<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';

require_admin_or_die();
$action = $_REQUEST['action'] ?? '';
$me = (int)$_SESSION['user_id'];

/** Login names: letters (Arabic or Latin), digits, dot, dash, underscore. */
function valid_username(string $u): bool
{
    return (bool)preg_match('/^[\p{L}\p{N}._-]{3,64}$/u', $u);
}

try {
    switch ($action) {
        case 'list': {
            $rows = $pdo->query(
                'SELECT u.id, u.username, u.full_name, u.phone, u.role, u.group_id, u.is_active, u.created_at, g.name AS group_name
                 FROM users u LEFT JOIN `groups` g ON g.id = u.group_id ORDER BY u.is_active DESC, u.role, u.username'
            )->fetchAll();
            $groups = $pdo->query('SELECT id, name FROM `groups` ORDER BY name')->fetchAll();
            json_out(['ok' => true, 'users' => $rows, 'groups' => $groups, 'me' => $me]);
        }

        case 'create': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
            $gid = (int)($_POST['group_id'] ?? 0) ?: null;
            $name = clean_text($_POST['full_name'] ?? null, 150);
            if (!valid_username($username)) json_out(['ok' => false, 'error' => 'اسم الدخول من 3 لـ 64 حرف (حروف أو أرقام أو . - _) من غير مسافات'], 400);
            if (mb_strlen($password) < 8) json_out(['ok' => false, 'error' => 'كلمة السر لازم 8 حروف على الأقل'], 400);
            $s = $pdo->prepare('SELECT 1 FROM users WHERE username = :u');
            $s->execute([':u' => $username]);
            if ($s->fetch()) json_out(['ok' => false, 'error' => 'اسم الدخول ده متاخد'], 400);
            if ($gid) {
                $s = $pdo->prepare('SELECT 1 FROM `groups` WHERE id = :g');
                $s->execute([':g' => $gid]);
                if (!$s->fetch()) $gid = null;
            }
            $pdo->prepare('INSERT INTO users (username, full_name, password_hash, role, group_id) VALUES (:u, :n, :h, :r, :g)')
                ->execute([':u' => $username, ':n' => $name, ':h' => password_hash($password, PASSWORD_DEFAULT), ':r' => $role, ':g' => $gid]);
            $id = (int)$pdo->lastInsertId();
            audit($pdo, 'user_create', 'user', $id, "$username ($role)");
            json_out(['ok' => true, 'id' => $id]);
        }

        case 'update': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
            $gid = (int)($_POST['group_id'] ?? 0) ?: null;
            $name = clean_text($_POST['full_name'] ?? null, 150);
            if ($id === $me && $role !== 'admin') json_out(['ok' => false, 'error' => 'مينفعش تشيل صلاحية الأدمن من نفسك'], 400);
            $pdo->prepare('UPDATE users SET role = :r, group_id = :g, full_name = :n WHERE id = :id')
                ->execute([':r' => $role, ':g' => $gid, ':n' => $name, ':id' => $id]);
            audit($pdo, 'user_update', 'user', $id, "role=$role group=" . ($gid ?? '-'));
            json_out(['ok' => true]);
        }

        case 'reset_password': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            $password = (string)($_POST['password'] ?? '');
            if (mb_strlen($password) < 8) json_out(['ok' => false, 'error' => 'كلمة السر لازم 8 حروف على الأقل'], 400);
            $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
                ->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $id]);
            audit($pdo, 'user_password_reset', 'user', $id);
            json_out(['ok' => true]);
        }

        case 'set_active': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            $active = (int)!empty($_POST['active']);
            if ($id === $me && !$active) json_out(['ok' => false, 'error' => 'مينفعش توقف حسابك'], 400);
            $pdo->prepare('UPDATE users SET is_active = :a WHERE id = :id')->execute([':a' => $active, ':id' => $id]);
            audit($pdo, $active ? 'user_activate' : 'user_deactivate', 'user', $id);
            json_out(['ok' => true]);
        }

        default:
            json_out(['ok' => false, 'error' => 'إجراء غير معروف'], 400);
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
