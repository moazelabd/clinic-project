<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sales_helpers.php';
require_admin_or_die();

try {
    $gid = active_group_id();
    $from = clean_text($_GET['from'] ?? null, 10) ?? date('Y-m-d', strtotime('-7 days'));
    $to = clean_text($_GET['to'] ?? null, 10) ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) json_out(['ok' => false, 'error' => 'تاريخ غير صحيح'], 400);
    $where = '(a.group_id = :g OR a.group_id IS NULL) AND a.created_at >= :f AND a.created_at < DATE_ADD(:t, INTERVAL 1 DAY)';
    $p = [':g' => $gid, ':f' => $from, ':t' => $to];
    if (!empty($_GET['user_id'])) { $where .= ' AND a.user_id = :u'; $p[':u'] = (int)$_GET['user_id']; }
    $stmt = $pdo->prepare("SELECT a.id, a.action, a.entity, a.entity_id, a.details, a.created_at, " . USER_DISPLAY . " AS username
                           FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE $where ORDER BY a.id DESC LIMIT 1000");
    $stmt->execute($p);
    json_out(['ok' => true, 'entries' => $stmt->fetchAll()]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'حصل خطأ في السيرفر'], 500);
}
