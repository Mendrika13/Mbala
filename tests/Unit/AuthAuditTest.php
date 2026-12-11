<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use flight\Engine;
use Flight;
use PDO;
use PHPUnit\Framework\TestCase;

class AuthAuditTest extends TestCase
{
    private PDO $db;
    private ?array $originalSession;
    private ?string $originalRemoteAddress;

    protected function setUp(): void
    {
        $this->originalSession = $_SESSION ?? null;
        $this->originalRemoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = '192.0.2.25';

        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                email_verified_at DATETIME NULL,
                pending_email TEXT NULL,
                email_verification_token_hash TEXT NULL,
                email_verification_expires_at DATETIME NULL,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'utilisateur\',
                is_active INTEGER NOT NULL DEFAULT 1,
                failed_attempts INTEGER NOT NULL DEFAULT 0,
                locked_until DATETIME NULL,
                reset_token TEXT NULL,
                reset_expires_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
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

        $app = new Engine();
        $app->map('db', fn(): PDO => $this->db);
        Flight::setEngine($app);
    }

    protected function tearDown(): void
    {
        if ($this->originalSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->originalSession;
        }

        if ($this->originalRemoteAddress === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->originalRemoteAddress;
        }
    }

    public function testUnknownLoginIsLoggedWithoutEmailOrPassword(): void
    {
        $_POST = ['email' => 'unknown@example.test', 'password' => 'NeverLogThisPassword'];

        (new AuthController())->login();

        $event = $this->db->query('SELECT * FROM audit_logs')->fetch();
        self::assertSame('LOGIN_FAILED_UNKNOWN', $event['action']);
        self::assertNull($event['user_id']);
        self::assertNull($event['entity_id']);
        self::assertSame('192.0.2.25', $event['ip_address']);
        self::assertStringNotContainsString('unknown@example.test', $event['details']);
        self::assertStringNotContainsString('NeverLogThisPassword', $event['details']);
    }

    public function testDisabledAndLockedAccountsAreLoggedWithKnownActor(): void
    {
        $disabledId = $this->createUser('disabled@example.test', 0, null);
        $lockedId = $this->createUser('locked@example.test', 1, date('Y-m-d H:i:s', time() + 600));

        $_POST = ['email' => 'disabled@example.test', 'password' => 'secret'];
        (new AuthController())->login();
        $_POST = ['email' => 'locked@example.test', 'password' => 'secret'];
        (new AuthController())->login();

        $events = $this->db->query(
            "SELECT action, user_id, entity_id, details FROM audit_logs ORDER BY id ASC"
        )->fetchAll();
        self::assertSame('LOGIN_BLOCKED_INACTIVE', $events[0]['action']);
        self::assertSame($disabledId, (int)$events[0]['user_id']);
        self::assertSame($disabledId, (int)$events[0]['entity_id']);
        self::assertSame('LOGIN_BLOCKED_LOCKED', $events[1]['action']);
        self::assertSame($lockedId, (int)$events[1]['user_id']);
        self::assertSame($lockedId, (int)$events[1]['entity_id']);
        foreach ($events as $event) {
            self::assertStringNotContainsString('@example.test', $event['details']);
            self::assertStringNotContainsString('secret', $event['details']);
        }
    }

    public function testUnverifiedAccountCannotLogin(): void
    {
        $userId = $this->createUser(
            'unverified@example.test',
            1,
            null,
            false
        );

        $_POST = ['email' => 'unverified@example.test', 'password' => 'correct-password'];
        (new AuthController())->login();

        $event = $this->db->query(
            'SELECT action, user_id, entity_id FROM audit_logs'
        )->fetch();
        self::assertFalse($event);
        self::assertArrayNotHasKey('user', $_SESSION);
        self::assertSame(
            'Confirmez votre adresse e-mail avant de vous connecter.',
            $_SESSION['flashes'][0]['message']
        );
        self::assertGreaterThan(0, $userId);
    }

    private function createUser(
        string $email,
        int $isActive,
        ?string $lockedUntil,
        bool $verified = true
    ): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (
                full_name, email, email_verified_at, password_hash, is_active, locked_until
             ) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            'Test user',
            $email,
            $verified ? gmdate('Y-m-d H:i:s') : null,
            password_hash('correct-password', PASSWORD_DEFAULT),
            $isActive,
            $lockedUntil,
        ]);

        return (int)$this->db->lastInsertId();
    }
}