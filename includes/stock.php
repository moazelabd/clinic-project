<?php
declare(strict_types=1);
/**
 * Stock lives in medicine_batches (one row per batch/expiry). medicines.stock is kept equal to the
 * sum of its batches, and medicines.expiry_date / batch_no mirror the batch that expires first,
 * so older screens keep working. Call these inside a transaction.
 */

function stock_recalc(PDO $pdo, int $mid): void
{
    $pdo->prepare('DELETE FROM medicine_batches WHERE medicine_id = :m AND qty <= 0')->execute([':m' => $mid]);
    $s = $pdo->prepare('SELECT COALESCE(SUM(qty),0) FROM medicine_batches WHERE medicine_id = :m');
    $s->execute([':m' => $mid]);
    $total = (int)$s->fetchColumn();
    $s = $pdo->prepare('SELECT batch_no, expiry_date FROM medicine_batches WHERE medicine_id = :m ORDER BY (expiry_date IS NULL), expiry_date, id LIMIT 1');
    $s->execute([':m' => $mid]);
    $first = $s->fetch() ?: ['batch_no' => null, 'expiry_date' => null];
    $pdo->prepare('UPDATE medicines SET stock = :s, batch_no = :b, expiry_date = :e WHERE id = :m')
        ->execute([':s' => $total, ':b' => $first['batch_no'], ':e' => $first['expiry_date'], ':m' => $mid]);
}

/** Stock that can be sold today (expired batches excluded). */
function stock_sellable(PDO $pdo, int $mid): int
{
    $s = $pdo->prepare('SELECT COALESCE(SUM(qty),0) FROM medicine_batches WHERE medicine_id = :m AND qty > 0 AND (expiry_date IS NULL OR expiry_date >= CURDATE())');
    $s->execute([':m' => $mid]);
    return (int)$s->fetchColumn();
}

/**
 * Take $qty out of a medicine, first-expiring batch first (FEFO), skipping expired batches.
 * Returns [[batch_id, qty, batch_no, expiry_date], ...] or null if not enough.
 */
function stock_take_fefo(PDO $pdo, int $mid, int $qty): ?array
{
    $s = $pdo->prepare('SELECT id, qty, batch_no, expiry_date FROM medicine_batches
                        WHERE medicine_id = :m AND qty > 0 AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                        ORDER BY (expiry_date IS NULL), expiry_date, id FOR UPDATE');
    $s->execute([':m' => $mid]);
    $out = [];
    $left = $qty;
    foreach ($s->fetchAll() as $b) {
        if ($left <= 0) break;
        $take = min($left, (int)$b['qty']);
        $out[] = [(int)$b['id'], $take, $b['batch_no'], $b['expiry_date']];
        $left -= $take;
    }
    if ($left > 0) return null;
    $u = $pdo->prepare('UPDATE medicine_batches SET qty = qty - :q WHERE id = :id');
    foreach ($out as [$bid, $take]) $u->execute([':q' => $take, ':id' => $bid]);
    stock_recalc($pdo, $mid);
    return $out;
}

/** Add qty to the batch with this number+expiry (creating it if needed). Returns the batch id. */
function stock_add(PDO $pdo, int $mid, ?string $batchNo, ?string $expiry, int $qty): int
{
    $s = $pdo->prepare('SELECT id FROM medicine_batches WHERE medicine_id = :m AND batch_no <=> :b AND expiry_date <=> :e LIMIT 1 FOR UPDATE');
    $s->execute([':m' => $mid, ':b' => $batchNo, ':e' => $expiry]);
    $id = $s->fetchColumn();
    if ($id) {
        $pdo->prepare('UPDATE medicine_batches SET qty = qty + :q WHERE id = :id')->execute([':q' => $qty, ':id' => $id]);
    } else {
        $pdo->prepare('INSERT INTO medicine_batches (medicine_id, batch_no, expiry_date, qty) VALUES (:m, :b, :e, :q)')
            ->execute([':m' => $mid, ':b' => $batchNo, ':e' => $expiry, ':q' => $qty]);
        $id = $pdo->lastInsertId();
    }
    stock_recalc($pdo, $mid);
    return (int)$id;
}

/** Valid Y-m-d date or null. */
function clean_date(?string $d): ?string
{
    $d = trim((string)$d);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
}

function medicine_exists(PDO $pdo, int $mid): bool
{
    $s = $pdo->prepare('SELECT 1 FROM medicines WHERE id = :m');
    $s->execute([':m' => $mid]);
    return (bool)$s->fetchColumn();
}

/** Take $qty from any batches (expired too), first-expiring first. For transfers. */
function stock_take_any(PDO $pdo, int $mid, int $qty): ?array
{
    $s = $pdo->prepare('SELECT id, qty, batch_no, expiry_date FROM medicine_batches WHERE medicine_id = :m AND qty > 0
                        ORDER BY (expiry_date IS NULL), expiry_date, id FOR UPDATE');
    $s->execute([':m' => $mid]);
    $out = []; $left = $qty;
    foreach ($s->fetchAll() as $b) {
        if ($left <= 0) break;
        $take = min($left, (int)$b['qty']);
        $out[] = [(int)$b['id'], $take, $b['batch_no'], $b['expiry_date']];
        $left -= $take;
    }
    if ($left > 0) return null;
    $u = $pdo->prepare('UPDATE medicine_batches SET qty = qty - :q WHERE id = :id');
    foreach ($out as [$bid, $take]) $u->execute([':q' => $take, ':id' => $bid]);
    stock_recalc($pdo, $mid);
    return $out;
}

/** The medicine with this name in a storage (spelling-tolerant), or a new one. Returns its id. */
function medicine_in_storage(PDO $pdo, int $storageId, string $name, float $price = 0, float $pct = 0): int
{
    $s = $pdo->prepare('SELECT id FROM medicines WHERE storage_id = :s AND ' . ar_sql('name') . ' = :n LIMIT 1');
    $s->execute([':s' => $storageId, ':n' => ar_normalize($name)]);
    $id = $s->fetchColumn();
    if ($id) return (int)$id;
    $pdo->prepare('INSERT INTO medicines (storage_id, name, stock, price, discount_pct) VALUES (:s, :n, 0, :p, :d)')
        ->execute([':s' => $storageId, ':n' => $name, ':p' => $price, ':d' => $pct]);
    return (int)$pdo->lastInsertId();
}
