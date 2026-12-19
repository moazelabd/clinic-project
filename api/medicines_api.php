<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stock.php';
require_once __DIR__ . '/../includes/audit.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_REQUEST['action'] ?? '';

/** True if the given storage belongs to the group the current user is working in. */
function storage_in_active_group(PDO $pdo, int $storageId): bool
{
    $gid = active_group_id();
    if (!$gid) return false;
    $stmt = $pdo->prepare('SELECT id FROM storages WHERE id = :sid AND group_id = :gid');
    $stmt->execute([':sid' => $storageId, ':gid' => $gid]);
    return (bool)$stmt->fetch();
}

/** True if the given medicine's storage belongs to the active group. */
function medicine_in_active_group(PDO $pdo, int $medId): bool
{
    $gid = active_group_id();
    if (!$gid) return false;
    $stmt = $pdo->prepare(
        'SELECT m.id FROM medicines m JOIN storages s ON s.id = m.storage_id WHERE m.id = :mid AND s.group_id = :gid'
    );
    $stmt->execute([':mid' => $medId, ':gid' => $gid]);
    return (bool)$stmt->fetch();
}

/** Price and default discount from the POST body. */
function medicine_extra_fields(): array
{
    $price = max(0, round((float)ar_normalize((string)($_POST['price'] ?? 0)), 2));
    $pct = min(100, max(0, round((float)ar_normalize((string)($_POST['discount_pct'] ?? 0)), 2)));
    return [':price' => $price, ':pct' => $pct];
}

/** Batches posted as JSON: [{batch_no, expiry_date, qty}]. Invalid rows are dropped. */
function posted_batches(): array
{
    $rows = json_decode((string)($_POST['batches'] ?? '[]'), true);
    $out = [];
    foreach (is_array($rows) ? $rows : [] as $r) {
        $q = (int)ar_normalize((string)($r['qty'] ?? 0));
        if ($q <= 0) continue;
        $out[] = [clean_text($r['batch_no'] ?? null, 50), clean_date($r['expiry_date'] ?? null), $q];
    }
    return $out;
}

try {
    switch ($action) {

        case 'list': {
            $storageId = (int)($_GET['storage_id'] ?? 0);
            $q = clean_text($_GET['q'] ?? null, 150);
            if ($storageId <= 0 || !storage_in_active_group($pdo, $storageId)) {
                json_out(['ok' => false, 'error' => 'بيانات غير صحيحة'], 400);
            }

            if ($q !== null) {
                // "smart" search: match anywhere in the name, case-insensitive,
                // ranks exact-prefix matches first.
                $n = ar_sql('name');
                $stmt = $pdo->prepare(
                    "SELECT id, name, image_path, stock, price, discount_pct, expiry_date, batch_no FROM medicines
                     WHERE storage_id = :sid AND $n LIKE :q
                     ORDER BY ($n LIKE :qprefix) DESC, name ASC
                     LIMIT 200"
                );
                $stmt->execute([':sid' => $storageId, ':q' => ar_like($q), ':qprefix' => ar_like($q, true)]);
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, name, image_path, stock, price, discount_pct, expiry_date, batch_no FROM medicines WHERE storage_id = :sid ORDER BY name ASC'
                );
                $stmt->execute([':sid' => $storageId]);
            }
            json_out(['ok' => true, 'medicines' => $stmt->fetchAll()]);
        }

        case 'get': {
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0 || !medicine_in_active_group($pdo, $id)) {
                json_out(['ok' => false, 'error' => 'غير موجود'], 404);
            }
            $stmt = $pdo->prepare('SELECT id, storage_id, name, image_path, stock, price, discount_pct, expiry_date, batch_no FROM medicines WHERE id = :id');
            $stmt->execute([':id' => $id]);
            json_out(['ok' => true, 'medicine' => $stmt->fetch()]);
        }

        case 'add': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $storageId = (int)($_POST['storage_id'] ?? 0);
            $name = clean_text($_POST['name'] ?? null, 200);
            if ($storageId <= 0 || !$name || !storage_in_active_group($pdo, $storageId)) {
                json_out(['ok' => false, 'error' => 'بيانات غير صحيحة'], 400);
            }
            $imagePath = handle_optional_image_upload('image', 'medicines');
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO medicines (storage_id, name, image_path, stock, price, discount_pct) VALUES (:sid, :name, :img, 0, :price, :pct)')
                ->execute([':sid' => $storageId, ':name' => $name, ':img' => $imagePath] + medicine_extra_fields());
            $id = (int)$pdo->lastInsertId();
            foreach (posted_batches() as [$bno, $exp, $q]) stock_add($pdo, $id, $bno, $exp, $q);
            $pdo->commit();
            audit($pdo, 'medicine_add', 'medicine', $id, $name);
            json_out(['ok' => true, 'id' => $id]);
        }

        // Name / price / discount / picture. Quantities are changed through the batches.
        case 'update': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            $name = clean_text($_POST['name'] ?? null, 200);
            if ($id <= 0 || !$name || !medicine_in_active_group($pdo, $id)) {
                json_out(['ok' => false, 'error' => 'بيانات غير صحيحة'], 400);
            }
            try {
                $newImage = handle_optional_image_upload('image', 'medicines');
            } catch (RuntimeException $e) {
                json_out(['ok' => false, 'error' => $e->getMessage()], 400);
            }
            $stmt = $pdo->prepare('SELECT name, price, discount_pct, image_path FROM medicines WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $old = $stmt->fetch();
            $f = medicine_extra_fields();
            $pdo->prepare('UPDATE medicines SET name = :name, price = :price, discount_pct = :pct' . ($newImage ? ', image_path = :img' : '') . ' WHERE id = :id')
                ->execute([':name' => $name, ':id' => $id] + $f + ($newImage ? [':img' => $newImage] : []));
            if ($newImage && $old['image_path']) delete_uploaded_file($old['image_path']);
            $chg = [];
            if ($old['name'] !== $name) $chg[] = 'الاسم: ' . $old['name'] . ' ← ' . $name;
            if ((float)$old['price'] !== $f[':price']) $chg[] = 'السعر: ' . (float)$old['price'] . ' ← ' . $f[':price'];
            if ((float)$old['discount_pct'] !== $f[':pct']) $chg[] = 'الخصم: ' . (float)$old['discount_pct'] . '% ← ' . $f[':pct'] . '%';
            if ($chg) audit($pdo, 'medicine_update', 'medicine', $id, $name . ' · ' . implode(' · ', $chg));
            json_out(['ok' => true]);
        }

        case 'batches': {
            $id = (int)($_GET['id'] ?? 0);
            if (!medicine_in_active_group($pdo, $id)) json_out(['ok' => false, 'error' => 'غير موجود'], 404);
            $stmt = $pdo->prepare('SELECT id, batch_no, expiry_date, qty FROM medicine_batches WHERE medicine_id = :m AND qty > 0 ORDER BY (expiry_date IS NULL), expiry_date, id');
            $stmt->execute([':m' => $id]);
            json_out(['ok' => true, 'batches' => $stmt->fetchAll()]);
        }

        // Admin: replace a medicine's batches (stock count / correction). Logged with before → after.
        case 'save_batches': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            if (!medicine_in_active_group($pdo, $id)) json_out(['ok' => false, 'error' => 'غير موجود'], 404);
            $new = posted_batches();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT stock, name FROM medicines WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $id]);
            $m = $stmt->fetch();
            $pdo->prepare('DELETE FROM medicine_batches WHERE medicine_id = :m')->execute([':m' => $id]);
            foreach ($new as [$bno, $exp, $q]) stock_add($pdo, $id, $bno, $exp, $q);
            stock_recalc($pdo, $id);
            $stmt = $pdo->prepare('SELECT stock FROM medicines WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $after = (int)$stmt->fetchColumn();
            $pdo->commit();
            audit($pdo, 'batches_update', 'medicine', $id, $m['name'] . ' · الستوك ' . (int)$m['stock'] . ' ← ' . $after);
            json_out(['ok' => true, 'stock' => $after]);
        }

        case 'delete': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0 || !medicine_in_active_group($pdo, $id)) {
                json_out(['ok' => false, 'error' => 'غير موجود'], 404);
            }
            $stmt = $pdo->prepare('SELECT image_path FROM medicines WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $img = $stmt->fetchColumn();
            $stmt = $pdo->prepare('SELECT name, stock FROM medicines WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $m = $stmt->fetch();
            $stmt = $pdo->prepare('DELETE FROM medicines WHERE id = :id');
            $stmt->execute([':id' => $id]);
            if ($img) delete_uploaded_file($img);
            audit($pdo, 'medicine_delete', 'medicine', $id, $m['name'] . ' · كان فيه ' . (int)$m['stock']);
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
