<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

$action = $_REQUEST['action'] ?? '';
$gid = require_active_group_or_die();

try {
    switch ($action) {
        case 'list': {
            $q = clean_text($_GET['q'] ?? null, 150);
            if ($q !== null) {
                $stmt = $pdo->prepare('SELECT id, name, phone, balance FROM customers WHERE group_id = :g AND ' . ar_sql('name') . ' LIKE :q ORDER BY name LIMIT 50');
                $stmt->execute([':g' => $gid, ':q' => ar_like($q)]);
            } else {
                $stmt = $pdo->prepare('SELECT id, name, phone, balance FROM customers WHERE group_id = :g ORDER BY name');
                $stmt->execute([':g' => $gid]);
            }
            json_out(['ok' => true, 'customers' => $stmt->fetchAll()]);
        }

        case 'add': {
            // any member who sells can add a new customer warehouse
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $name = clean_text($_POST['name'] ?? null, 200);
            $phone = clean_text($_POST['phone'] ?? null, 30);
            if (!$name) json_out(['ok' => false, 'error' => 'اكتب اسم المخزن'], 400);
            $stmt = $pdo->prepare('SELECT id FROM customers WHERE group_id = :g AND ' . ar_sql('name') . ' = :n');
            $stmt->execute([':g' => $gid, ':n' => ar_normalize($name)]);
            if ($id = $stmt->fetchColumn()) {
                json_out(['ok' => true, 'id' => (int)$id, 'existing' => true]);
            }
            $stmt = $pdo->prepare('INSERT INTO customers (group_id, name, phone) VALUES (:g, :n, :p)');
            $stmt->execute([':g' => $gid, ':n' => $name, ':p' => $phone]);
            json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
        }

        // Account statement: invoices (+) and payments (−), newest first.
        case 'statement': {
            $id = (int)($_GET['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT id, name, phone, balance FROM customers WHERE id = :id AND group_id = :g');
            $stmt->execute([':id' => $id, ':g' => $gid]);
            $c = $stmt->fetch();
            if (!$c) json_out(['ok' => false, 'error' => 'العميل مش موجود'], 404);
            $stmt = $pdo->prepare(
                "(SELECT 'sale' AS kind, s.id, s.total AS amount, s.status, s.created_at, NULL AS note
                    FROM sales s WHERE s.customer_id = :c1)
                 UNION ALL
                 (SELECT 'payment' AS kind, p.id, p.amount, 'active' AS status, p.created_at, p.note
                    FROM customer_payments p WHERE p.customer_id = :c2)
                 ORDER BY created_at DESC, id DESC LIMIT 300"
            );
            $stmt->execute([':c1' => $id, ':c2' => $id]);
            json_out(['ok' => true, 'customer' => $c, 'entries' => $stmt->fetchAll()]);
        }

        // Record money collected from a customer: lowers their debt.
        case 'pay': {
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $id = (int)($_POST['customer_id'] ?? 0);
            $amount = round((float)ar_normalize((string)($_POST['amount'] ?? '0')), 2);
            $note = clean_text($_POST['note'] ?? null, 255);
            if ($amount <= 0 || $amount > 100000000) json_out(['ok' => false, 'error' => 'المبلغ مش صحيح'], 400);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id FROM customers WHERE id = :id AND group_id = :g FOR UPDATE');
            $stmt->execute([':id' => $id, ':g' => $gid]);
            if (!$stmt->fetch()) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'العميل مش موجود'], 404); }
            $pdo->prepare('INSERT INTO customer_payments (group_id, customer_id, amount, note, created_by) VALUES (:g, :c, :a, :n, :u)')
                ->execute([':g' => $gid, ':c' => $id, ':a' => $amount, ':n' => $note, ':u' => (int)$_SESSION['user_id']]);
            $pdo->prepare('UPDATE customers SET balance = balance - :a WHERE id = :id')->execute([':a' => $amount, ':id' => $id]);
            $pdo->commit();
            json_out(['ok' => true]);
        }

        // Admin: undo a payment entered by mistake.
        case 'delete_payment': {
            require_admin_or_die();
            csrf_require_or_die($_POST['csrf_token'] ?? null);
            $pid = (int)($_POST['id'] ?? 0);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id, customer_id, amount FROM customer_payments WHERE id = :id AND group_id = :g FOR UPDATE');
            $stmt->execute([':id' => $pid, ':g' => $gid]);
            $p = $stmt->fetch();
            if (!$p) { $pdo->rollBack(); json_out(['ok' => false, 'error' => 'الدفعة مش موجودة'], 404); }
            $pdo->prepare('UPDATE customers SET balance = balance + :a WHERE id = :id')->execute([':a' => $p['amount'], ':id' => $p['customer_id']]);
            $pdo->prepare('DELETE FROM customer_payments WHERE id = :id')->execute([':id' => $pid]);
            $pdo->commit();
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
