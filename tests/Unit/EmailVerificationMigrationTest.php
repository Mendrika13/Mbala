<?php

declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/migrations/003_email_verification.php';

class EmailVerificationMigrationTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT "utilisateur"
            )'
        );
        $this->db->exec(
            "INSERT INTO users (full_name, email, password_hash)
             VALUES ('Utilisateur', 'user@example.test', 'hash')"
        );
    }

    public function testMigrationIsReentrantAndAddsVerificationFields(): void
    {
        // @phpstan-ignore-next-line La migration est chargée au-dessus du fichier.
        applyEmailVerificationMigration($this->db);
        // @phpstan-ignore-next-line La migration est chargée au-dessus du fichier.
        applyEmailVerificationMigration($this->db);

        $columns = [];
        foreach ($this->db->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[] = $column['name'];
        }

        self::assertContains('email_verified_at', $columns);
        self::assertContains('pending_email', $columns);
        self::assertContains('email_verification_token_hash', $columns);
        self::assertContains('email_verification_expires_at', $columns);
        self::assertNotNull(
            $this->db->query('SELECT email_verified_at FROM users WHERE id = 1')->fetchColumn()
        );
    }

    public function testPendingEmailCannotMatchActiveOrAnotherPendingEmail(): void
    {
        // @phpstan-ignore-next-line La migration est chargée au-dessus du fichier.
        applyEmailVerificationMigration($this->db);

        try {
            $this->db->exec(
                "UPDATE users SET pending_email = 'USER@example.test' WHERE id = 1"
            );
            self::fail('Une adresse en attente ne peut pas être identique à l’adresse active.');
        } catch (PDOException $exception) {
            self::assertStringContainsString('pending email is already used', $exception->getMessage());
        }

        $this->db->exec(
            "INSERT INTO users (full_name, email, password_hash, pending_email)
             VALUES ('Deuxième utilisateur', 'second@example.test', 'hash', 'pending@example.test')"
        );

        try {
            $this->db->exec(
                "UPDATE users SET pending_email = 'PENDING@example.test' WHERE id = 1"
            );
            self::fail('Deux adresses en attente ne peuvent pas être identiques.');
        } catch (PDOException $exception) {
            self::assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
        }
    }
}
