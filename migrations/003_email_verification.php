<?php

declare(strict_types=1);

function applyEmailVerificationMigration(PDO $pdo): void
{
    $columns = [];
    foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $columns[(string)$column['name']] = true;
    }

    $definitions = [
        'email_verified_at' => 'DATETIME NULL',
        'pending_email' => 'TEXT NULL',
        'email_verification_token_hash' => 'TEXT NULL',
        'email_verification_expires_at' => 'DATETIME NULL',
    ];

    $isInitialMigration = !isset($columns['email_verified_at']);
    foreach ($definitions as $name => $definition) {
        if (!isset($columns[$name])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN {$name} {$definition}");
        }
    }

    if ($isInitialMigration) {
        $pdo->exec(
            'UPDATE users
             SET email_verified_at = CURRENT_TIMESTAMP
             WHERE email_verified_at IS NULL'
        );
    }

    $pdo->exec(
        'CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email_normalized
         ON users(LOWER(email))'
    );
    $pdo->exec(
        'CREATE UNIQUE INDEX IF NOT EXISTS idx_users_pending_email_normalized
         ON users(LOWER(pending_email))
         WHERE pending_email IS NOT NULL'
    );
    $pdo->exec(
        'CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email_verification_token_hash
         ON users(email_verification_token_hash)
         WHERE email_verification_token_hash IS NOT NULL'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS email_verification_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email_hash TEXT NOT NULL,
            ip_hash TEXT NOT NULL,
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $pdo->exec(
        'CREATE INDEX IF NOT EXISTS idx_email_verification_requests_email
         ON email_verification_requests(email_hash, requested_at)'
    );
    $pdo->exec(
        'CREATE INDEX IF NOT EXISTS idx_email_verification_requests_ip
         ON email_verification_requests(ip_hash, requested_at)'
    );

    $pdo->exec(
        "CREATE TRIGGER IF NOT EXISTS users_pending_email_not_active_insert
         BEFORE INSERT ON users
         WHEN NEW.pending_email IS NOT NULL
          AND EXISTS (
              SELECT 1 FROM users
              WHERE LOWER(email) = LOWER(NEW.pending_email)
          )
         BEGIN
             SELECT RAISE(ABORT, 'pending email is already used');
         END"
    );
    $pdo->exec(
        "CREATE TRIGGER IF NOT EXISTS users_pending_email_not_active_update
         BEFORE UPDATE OF pending_email ON users
         WHEN NEW.pending_email IS NOT NULL
          AND EXISTS (
              SELECT 1 FROM users
              WHERE LOWER(email) = LOWER(NEW.pending_email)
          )
         BEGIN
             SELECT RAISE(ABORT, 'pending email is already used');
         END"
    );
}
