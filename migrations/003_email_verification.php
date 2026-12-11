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

    foreach ($definitions as $name => $definition) {
        if (!isset($columns[$name])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN {$name} {$definition}");
        }
    }

    $pdo->exec(
        'UPDATE users
         SET email_verified_at = CURRENT_TIMESTAMP
         WHERE email_verified_at IS NULL'
    );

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
