<?php
declare(strict_types=1);
/**
 * Team allocations: the admin hands a quantity of a medicine to a team member,
 * the member records what they sold from it (quantity + a required note).
 * Sales of this kind are kept in `legacy_sales` (the table that used to be called `sales`).
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sales_helpers.php';
require_once __DIR__ . '/../includes/audit.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_REQUEST['action'] ?? '';
$me = (int)$_SESSION['user_id'];

try {
    switch ($action) {

        // ---- any logged-in user: my own assignments in the active group ----
        case 'my_list': {
            $gid = active_group_id();
            if (!$gid) json_out(['ok' => true, 'assignments' => []]);
            $stmt = $pdo->prepare(
                'SELECT a.id, a.allocated_qty, a.remaining_qty, m.name AS medicine_name, s.name AS storage_name
                 FROM assignments a
                 JOIN medicines m ON m.id = a.medicine_id
                 JOIN storages s ON s.id = m.storage_id
                 WHERE a.user_id = :uid AND a.group_id = :gid
                 ORDER BY a.created_at DESC'
            );
            $stmt->execute([':uid' => $me, ':gid' => $gid]);
            json_out(['ok' => true, 'assignments' => $stmt->fetchAll()]);
        }

        // ---- any logged-in user: record a sale from one of MY assignments ----
        case 'sell': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $gid = require_active_group_or_die();
            $aid = (int)($_POST['assignment_id'] ?? 0);
            $qty = (int)($_POST['quantity'] ?? 0);
            $reason = clean_text($_POST['reason'] ?? null, 2000);
            if ($aid <= 0 || $qty <= 0) json_out(['ok' => false, 'error' => 'اكتب كمية صحيحة'], 400);
            if (!$reason) json_out(['ok' => false, 'error' => 'السبب إجباري'], 400);

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id, medicine_id, remaining_qty FROM assignments WHERE id = :id AND user_id = :uid AND group_id = :gid FOR UPDATE');
            $stmt->execute([':id' => $aid, ':uid' => $me, ':gid' => $gid]);
            $a = $stmt->fetch();
            if (!$a) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'التخصيص ده مش بتاعك'], 404); }
            if ((int)$a['remaining_qty'] < $qty) {
                $pdo->rollBack();
                json_out(['ok' => false, 'error' => 'الكمية أكبر من المتبقي معاك (' . (int)$a['remaining_qty'] . ')'], 400);
            }
            $pdo->prepare('UPDATE assignments SET remaining_qty = remaining_qty - :q WHERE id = :id')->execute([':q' => $qty, ':id' => $aid]);
            $pdo->prepare('INSERT INTO legacy_sales (assignment_id, user_id, medicine_id, group_id, quantity, reason) VALUES (:a, :u, :m, :g, :q, :r)')
                ->execute([':a' => $aid, ':u' => $me, ':m' => $a['medicine_id'], ':g' => $gid, ':q' => $qty, ':r' => $reason]);
            $pdo->commit();
            audit($pdo, 'team_sale', 'assignment', $aid, $qty . ' · ' . $reason);
            json_out(['ok' => true]);
        }

        // ---- my sales history (from assignments) ----
        case 'my_history': {
            $gid = active_group_id();
            if (!$gid) json_out(['ok' => true, 'sales' => []]);
            $stmt = $pdo->prepare(
                'SELECT t.id, t.quantity, t.reason, t.created_at, m.name AS medicine_name
                 FROM legacy_sales t LEFT JOIN medicines m ON m.id = t.medicine_id
                 WHERE t.user_id = :uid AND t.group_id = :gid ORDER BY t.id DESC LIMIT 300'
            );
            $stmt->execute([':uid' => $me, ':gid' => $gid]);
            json_out(['ok' => true, 'sales' => $stmt->fetchAll()]);
        }

        // ---- admin: sales history of the whole group ----
        case 'group_history': {
            require_admin_or_die();
            $gid = require_active_group_or_die();
            $stmt = $pdo->prepare(
                'SELECT t.id, t.quantity, t.reason, t.created_at, m.name AS medicine_name, ' . USER_DISPLAY . ' AS username
                 FROM legacy_sales t LEFT JOIN medicines m ON m.id = t.medicine_id JOIN users u ON u.id = t.user_id
                 WHERE t.group_id = :gid ORDER BY t.id DESC LIMIT 500'
            );
            $stmt->execute([':gid' => $gid]);
            json_out(['ok' => true, 'sales' => $stmt->fetchAll()]);
        }

        // ---- admin: regular members of the active group (for the assignment dropdown) ----
        case 'group_users': {
            require_admin_or_die();
            $gid = require_active_group_or_die();
            $stmt = $pdo->prepare("SELECT u.id, " . USER_DISPLAY . " AS username FROM users u WHERE u.group_id = :gid AND u.role = 'user' ORDER BY username");
            $stmt->execute([':gid' => $gid]);
            json_out(['ok' => true, 'users' => $stmt->fetchAll()]);
        }

        // ---- admin: every medicine available in the active group ----
        case 'available_medicines': {
            require_admin_or_die();
            $gid = require_active_group_or_die();
            $stmt = $pdo->prepare(
                'SELECT m.id, m.name, m.stock, s.name AS storage_name
                 FROM medicines m JOIN storages s ON s.id = m.storage_id
                 WHERE s.group_id = :gid ORDER BY m.name ASC'
            );
            $stmt->execute([':gid' => $gid]);
            json_out(['ok' => true, 'medicines' => $stmt->fetchAll()]);
        }

        // ---- admin: everything assigned to everyone in the active group ----
        case 'list_for_group': {
            require_admin_or_die();
            $gid = require_active_group_or_die();
            $stmt = $pdo->prepare(
                'SELECT a.id, a.user_id, ' . USER_DISPLAY . ' AS username, a.allocated_qty, a.remaining_qty, m.name AS medicine_name
                 FROM assignments a
                 JOIN users u ON u.id = a.user_id
                 JOIN medicines m ON m.id = a.medicine_id
                 WHERE a.group_id = :gid
                 ORDER BY username ASC, a.created_at DESC'
            );
            $stmt->execute([':gid' => $gid]);
            json_out(['ok' => true, 'assignments' => $stmt->fetchAll()]);
        }

        // ---- admin: assign a medicine + quantity to a user (tops up an existing allocation) ----
        case 'create': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $gid = require_active_group_or_die();
            $userId = (int)($_POST['user_id'] ?? 0);
            $medicineId = (int)($_POST['medicine_id'] ?? 0);
            $qty = (int)($_POST['qty'] ?? 0);
            if ($userId <= 0 || $medicineId <= 0 || $qty <= 0) {
                json_out(['ok' => false, 'error' => 'بيانات غير صحيحة'], 400);
            }
            $stmt = $pdo->prepare("SELECT id FROM users WHERE id = :uid AND group_id = :gid AND role = 'user'");
            $stmt->execute([':uid' => $userId, ':gid' => $gid]);
            if (!$stmt->fetch()) json_out(['ok' => false, 'error' => 'اليوزر ده مش عضو في الجروب ده'], 400);
            $stmt = $pdo->prepare('SELECT m.id FROM medicines m JOIN storages s ON s.id = m.storage_id WHERE m.id = :mid AND s.group_id = :gid');
            $stmt->execute([':mid' => $medicineId, ':gid' => $gid]);
            if (!$stmt->fetch()) json_out(['ok' => false, 'error' => 'الدواء ده مش موجود في الجروب ده'], 400);

            $stmt = $pdo->prepare('SELECT id FROM assignments WHERE group_id = :gid AND user_id = :uid AND medicine_id = :mid');
            $stmt->execute([':gid' => $gid, ':uid' => $userId, ':mid' => $medicineId]);
            $existing = $stmt->fetch();
            if ($existing) {
                $pdo->prepare('UPDATE assignments SET allocated_qty = allocated_qty + :q1, remaining_qty = remaining_qty + :q2 WHERE id = :id')
                    ->execute([':q1' => $qty, ':q2' => $qty, ':id' => $existing['id']]);
                json_out(['ok' => true, 'id' => (int)$existing['id'], 'merged' => true]);
            }
            $pdo->prepare('INSERT INTO assignments (group_id, user_id, medicine_id, allocated_qty, remaining_qty, created_by) VALUES (:gid, :uid, :mid, :q1, :q2, :by)')
                ->execute([':gid' => $gid, ':uid' => $userId, ':mid' => $medicineId, ':q1' => $qty, ':q2' => $qty, ':by' => $me]);
            $newId = (int)$pdo->lastInsertId();
            audit($pdo, 'assignment_create', 'assignment', $newId, 'user #' . $userId . ' · medicine #' . $medicineId . ' · ' . $qty);
            json_out(['ok' => true, 'id' => $newId, 'merged' => false]);
        }

        // ---- admin: change an assignment's total; what was already sold stays sold ----
        case 'update': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $gid = require_active_group_or_die();
            $id = (int)($_POST['id'] ?? 0);
            $newAllocated = (int)($_POST['allocated_qty'] ?? -1);
            if ($id <= 0 || $newAllocated < 0) json_out(['ok' => false, 'error' => 'بيانات غير صحيحة'], 400);
            $stmt = $pdo->prepare('SELECT * FROM assignments WHERE id = :id AND group_id = :gid');
            $stmt->execute([':id' => $id, ':gid' => $gid]);
            $a = $stmt->fetch();
            if (!$a) json_out(['ok' => false, 'error' => 'التخصيص ده مش موجود'], 404);
            $alreadySold = (int)$a['allocated_qty'] - (int)$a['remaining_qty'];
            $newRemaining = max(0, $newAllocated - $alreadySold);
            $pdo->prepare('UPDATE assignments SET allocated_qty = :a, remaining_qty = :r WHERE id = :id')
                ->execute([':a' => $newAllocated, ':r' => $newRemaining, ':id' => $id]);
            json_out(['ok' => true, 'remaining_qty' => $newRemaining]);
        }

        // ---- admin: delete an assignment (its sales history stays) ----
        case 'delete': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $gid = require_active_group_or_die();
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT id FROM assignments WHERE id = :id AND group_id = :gid');
            $stmt->execute([':id' => $id, ':gid' => $gid]);
            if (!$stmt->fetch()) json_out(['ok' => false, 'error' => 'التخصيص ده مش موجود'], 404);
            $pdo->prepare('DELETE FROM assignments WHERE id = :id')->execute([':id' => $id]);
            json_out(['ok' => true]);
        }

        default:
            json_out(['ok' => false, 'error' => 'إجراء غير معروف'], 400);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
