<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Utils\Database;
use App\Utils\Env;

$root = dirname(__DIR__);
Env::load($root . '/.env');

$dbPath = $root . '/' . ($_ENV['DB_PATH'] ?? 'database/mbala.sqlite');
if (file_exists($dbPath)) {
    unlink($dbPath);
}

$pdo = Database::getConnection($dbPath);

$schemaSql = file_get_contents($root . '/migrations/001_schema.sql');
$pdo->exec($schemaSql);

$categoryMigration = file_get_contents($root . '/migrations/002_category_updated_at.sql');
$pdo->exec($categoryMigration);
$passwordResetMigration = file_get_contents($root . '/migrations/003_password_reset_security.sql');
$pdo->exec($passwordResetMigration);
$orderStatusHistoryMigration = file_get_contents($root . '/migrations/004_order_status_history.sql');
$pdo->exec($orderStatusHistoryMigration);

$emailVerificationMigration = $root . '/migrations/003_email_verification.php';
require_once $emailVerificationMigration;
applyEmailVerificationMigration($pdo);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS _migrations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        applied_at TEXT NOT NULL
    )'
);
$migrationStmt = $pdo->prepare('INSERT INTO _migrations (name, applied_at) VALUES (?, ?)');
foreach ([
    '001_schema.sql',
    '002_category_updated_at.sql',
    '003_password_reset_security.sql',
    '003_email_verification.php',
    '004_order_status_history.sql'
] as $migrationName) {
    $migrationStmt->execute([$migrationName, date('c')]);
}

$seedSql = file_get_contents($root . '/database/seed.sql');
$pdo->exec($seedSql);

// Insertion des utilisateurs par défaut avec password_hash()
$users = [
    ['Administrateur Mbala', 'admin@mbala.mg', password_hash('Admin123!', PASSWORD_DEFAULT), 'administrateur'],
    ['Gestionnaire Boutique', 'gestion@mbala.mg', password_hash('Gestion123!', PASSWORD_DEFAULT), 'gestionnaire'],
    ['Employé Vendeur', 'employe@mbala.mg', password_hash('Employe123!', PASSWORD_DEFAULT), 'utilisateur'],
];

$stmt = $pdo->prepare(
    'INSERT INTO users (full_name, email, email_verified_at, password_hash, role, is_active)
     VALUES (?, ?, CURRENT_TIMESTAMP, ?, ?, 1)'
);
foreach ($users as $u) {
    $stmt->execute($u);
}

// Commandes initiales de démonstration + décrémentation cohérente du stock
$ordersData = [
    [
        'reference' => 'CMD-2026-0001',
        'customer_id' => 1,
        'user_id' => 3,
        'status' => 'livree',
        'notes' => 'Retrait en boutique effectué',
        'items' => [
            ['product_id' => 1, 'qty' => 2],
            ['product_id' => 6, 'qty' => 1],
        ],
    ],
    [
        'reference' => 'CMD-2026-0002',
        'customer_id' => 2,
        'user_id' => 3,
        'status' => 'confirmee',
        'notes' => 'Préparation en cours',
        'items' => [
            ['product_id' => 4, 'qty' => 1],
            ['product_id' => 9, 'qty' => 1],
        ],
    ],
    [
        'reference' => 'CMD-2026-0003',
        'customer_id' => 3,
        'user_id' => 2,
        'status' => 'en_attente',
        'notes' => 'Client passe demain matin',
        'items' => [
            ['product_id' => 8, 'qty' => 1],
        ],
    ],
];

$prodStmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
$orderStmt = $pdo->prepare('INSERT INTO orders (reference, customer_id, user_id, status, total_amount, notes) VALUES (?, ?, ?, ?, ?, ?)');
$itemStmt = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name_snapshot, size_snapshot, color_snapshot, unit_price, quantity, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$stockStmt = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');

foreach ($ordersData as $ord) {
    $pdo->beginTransaction();
    $total = 0.0;
    $resolvedItems = [];
    foreach ($ord['items'] as $it) {
        $prodStmt->execute([$it['product_id']]);
        $p = $prodStmt->fetch();
        $sub = (float)$p['price'] * $it['qty'];
        $total += $sub;
        $resolvedItems[] = [$p, $it['qty'], $sub];
    }
    $orderStmt->execute([$ord['reference'], $ord['customer_id'], $ord['user_id'], $ord['status'], $total, $ord['notes']]);
    $orderId = (int)$pdo->lastInsertId();
    foreach ($resolvedItems as [$p, $qty, $sub]) {
        $itemStmt->execute([$orderId, $p['id'], $p['name'], $p['size'], $p['color'], $p['price'], $qty, $sub]);
        $stockStmt->execute([$qty, $p['id']]);
    }
    $pdo->prepare(
        'INSERT INTO order_status_history (order_id, from_status, to_status, changed_by)
         VALUES (?, NULL, ?, ?)'
    )->execute([$orderId, $ord['status'], $ord['user_id']]);
    $pdo->commit();
}

$pdo->prepare('INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (1, ?, ?, NULL, ?, ?)')
    ->execute(['INIT_DB', 'system', 'Initialisation de la base de données de démonstration Mbala', '127.0.0.1']);

echo "Base de données Mbala initialisée avec succès : {$dbPath}\n";
