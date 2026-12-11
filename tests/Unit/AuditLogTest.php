<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\AuditLog;
use PDO;
use PHPUnit\Framework\TestCase;

class AuditLogTest extends TestCase
{
    private PDO $db;
    private AuditLog $auditLog;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                action TEXT NOT NULL,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NULL,
                details TEXT NULL,
                ip_address TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec("INSERT INTO users (id, full_name, email) VALUES (1, 'Administrateur', 'admin@example.test')");
        $this->db->exec("INSERT INTO users (id, full_name, email) VALUES (2, 'Gestionnaire', 'manager@example.test')");
        $this->db->exec(
            "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, created_at)
             VALUES (1, 'CHANGE_ROLE', 'users', 2, 'Rôle modifié.', '2026-12-10 09:00:00')"
        );
        $this->db->exec(
            "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, created_at)
             VALUES (NULL, 'LOGIN_FAILED_UNKNOWN', 'users', NULL, 'Échec de connexion.', '2026-12-11 10:00:00')"
        );
        $this->db->exec(
            "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, created_at)
             VALUES (1, 'LOGIN_FAILED', 'users', 1, 'Échec de connexion.', '2026-12-11 11:00:00')"
        );

        $this->auditLog = new AuditLog($this->db);
    }

    public function testPaginationFiltersByActionUnknownUserAndDateRange(): void
    {
        $result = $this->auditLog->paginate(1, 20, [
            'action' => 'LOGIN_FAILED_UNKNOWN',
            'user_id' => 'unknown',
            'date_from' => '2026-12-11',
            'date_to' => '2026-12-11',
        ]);

        self::assertSame(1, $result['total']);
        self::assertCount(1, $result['items']);
        self::assertSame('LOGIN_FAILED_UNKNOWN', $result['items'][0]['action']);
        self::assertNull($result['items'][0]['user_id']);
        self::assertArrayNotHasKey('user_email', $result['items'][0]);
    }

    public function testPaginationFiltersByUserAndKeepsPageState(): void
    {
        $result = $this->auditLog->paginate(2, 1, ['user_id' => 1]);

        self::assertSame(2, $result['total']);
        self::assertSame(2, $result['page']);
        self::assertSame(2, $result['pages']);
        self::assertCount(1, $result['items']);
        self::assertSame(1, (int)$result['items'][0]['user_id']);
    }

    public function testPreparedActionFilterDoesNotAcceptSqlFragments(): void
    {
        $result = $this->auditLog->paginate(1, 20, ['action' => "LOGIN_FAILED' OR 1=1 --"]);

        self::assertSame(0, $result['total']);
        self::assertSame([], $result['items']);
    }

    public function testDetailsRedactPasswordAndTokenOnWriteAndRead(): void
    {
        $this->auditLog->log(
            1,
            'TEST_SECRET',
            'users',
            1,
            'password=Plain Password; lien /mot-de-passe-reinitialiser?token=RawToken'
        );

        $result = $this->auditLog->paginate(1, 20, ['action' => 'TEST_SECRET']);
        $details = (string)$result['items'][0]['details'];

        self::assertStringNotContainsString('Plain Password', $details);
        self::assertStringNotContainsString('RawToken', $details);
        self::assertStringContainsString('[masqué]', $details);
    }

    public function testAvailableActionsAndUsersAreSuitableForFilters(): void
    {
        self::assertSame(['CHANGE_ROLE', 'LOGIN_FAILED', 'LOGIN_FAILED_UNKNOWN'], $this->auditLog->availableActions());
        self::assertSame(
            [
                ['id' => 1, 'full_name' => 'Administrateur'],
                ['id' => 2, 'full_name' => 'Gestionnaire'],
            ],
            $this->auditLog->availableUsers()
        );
    }
}