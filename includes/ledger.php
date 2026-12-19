<?php
declare(strict_types=1);
/**
 * A customer's account movements, oldest first, with a running balance:
 *   invoice (+total), return (−value), payment (−amount).
 * Cancelled invoices and their returns cancel out to zero, so they are left out.
 */
function customer_ledger(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare(
        "(SELECT 'sale' AS kind, s.id, s.id AS ref, s.total AS amount, s.created_at, NULL AS note
            FROM sales s WHERE s.customer_id = :c1 AND s.status = 'active')
         UNION ALL
         (SELECT 'return' AS kind, r.id, r.sale_id AS ref, r.total AS amount, r.created_at, r.reason AS note
            FROM sale_returns r JOIN sales s ON s.id = r.sale_id WHERE r.customer_id = :c2 AND s.status = 'active')
         UNION ALL
         (SELECT 'payment' AS kind, p.id, p.id AS ref, p.amount, p.created_at, p.note
            FROM customer_payments p WHERE p.customer_id = :c3)
         ORDER BY created_at, kind DESC, id"
    );
    $stmt->execute([':c1' => $customerId, ':c2' => $customerId, ':c3' => $customerId]);
    $bal = 0.0;
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $amt = (float)$r['amount'];
        $bal += $r['kind'] === 'sale' ? $amt : -$amt;
        $r['debit'] = $r['kind'] === 'sale' ? $amt : 0.0;
        $r['credit'] = $r['kind'] === 'sale' ? 0.0 : $amt;
        $r['balance'] = round($bal, 2);
        $rows[] = $r;
    }
    return $rows;
}
