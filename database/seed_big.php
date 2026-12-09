<?php
// Usage : php database/seed_big.php 5000
$count = (int)($argv[1] ?? 5000);

$pdo = new PDO('sqlite:' . __DIR__ . '/mbala.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');

$customers = $pdo->query('SELECT id FROM customers')->fetchAll(PDO::FETCH_COLUMN);
$users = $pdo->query('SELECT id FROM users')->fetchAll(PDO::FETCH_COLUMN);
$products = $pdo->query('SELECT id, name, size, color, price FROM products')->fetchAll();
$statuses = ['en_attente', 'confirmee', 'preparee', 'livree', 'annulee'];
$runId = bin2hex(random_bytes(2));

$orderStmt = $pdo->prepare(
    'INSERT INTO orders (reference, customer_id, user_id, status, total_amount, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$itemStmt = $pdo->prepare(
    'INSERT INTO order_items (order_id, product_id, product_name_snapshot, size_snapshot, color_snapshot, unit_price, quantity, subtotal)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);

$start = microtime(true);
$pdo->beginTransaction();
for ($i = 1; $i <= $count; $i++) {
    $date = date('Y-m-d H:i:s', time() - random_int(0, 365 * 86400));

    $lines = [];
    $total = 0.0;
    foreach ((array)array_rand($products, random_int(1, 3)) as $key) {
        $p = $products[$key];
        $qty = random_int(1, 4);
        $sub = (float)$p['price'] * $qty;
        $total += $sub;
        $lines[] = [$p, $qty, $sub];
    }

    $orderStmt->execute([
        "TEST-{$runId}-{$i}",
        $customers[array_rand($customers)],
        $users[array_rand($users)],
        $statuses[array_rand($statuses)],
        $total,
        $date,
        $date,
    ]);
    $orderId = (int)$pdo->lastInsertId();

    foreach ($lines as [$p, $qty, $sub]) {
        $itemStmt->execute([$orderId, $p['id'], $p['name'], $p['size'], $p['color'], $p['price'], $qty, $sub]);
    }
}
$pdo->commit();
echo "$count commandes ajoutées en " . round(microtime(true) - $start, 2) . " s\n";
echo 'Total dans la base : ' . $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() . " commandes\n\n";

// Mesure de trois requêtes proches de celles de la liste
$base = 'FROM orders o JOIN customers c ON c.id = o.customer_id JOIN users u ON u.id = o.user_id WHERE o.deleted_at IS NULL';
$tests = [
    'Liste triée par total (page 1)' => "SELECT o.*, c.full_name $base ORDER BY o.total_amount DESC, o.id DESC LIMIT 10",
    'Recherche texte « Rabe »' => "SELECT o.*, c.full_name $base AND (o.reference LIKE '%Rabe%' OR c.full_name LIKE '%Rabe%' OR c.phone LIKE '%Rabe%') ORDER BY o.created_at DESC LIMIT 10",
    'Comptage avec filtre statut + dates' => "SELECT COUNT(*) $base AND o.status = 'livree' AND o.created_at >= '2026-01-01 00:00:00' AND o.created_at <= '2026-12-31 23:59:59'",
];
foreach ($tests as $label => $sql) {
    $t = microtime(true);
    $pdo->query($sql)->fetchAll();
    echo str_pad($label, 40) . round((microtime(true) - $t) * 1000, 1) . " ms\n";
}