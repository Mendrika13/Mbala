<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\User;
use App\Utils\PasswordResetMailer;
use App\Utils\Session;
use PDO;
use PHPUnit\Framework\TestCase;

class UserProfileTest extends TestCase
{
    private PDO $db;
    private User $users;

    protected function setUp(): void
    {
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
                reset_token TEXT NULL,
                reset_expires_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec(
            'CREATE TABLE password_reset_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email_hash TEXT NOT NULL,
                ip_hash TEXT NOT NULL,
                requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->users = new User($this->db);
    }

    public function testProfileCanBeUpdatedWithoutChangingRoleFromPostedData(): void
    {
        $userId = $this->createUser('Employé', 'employee@example.test', 'gestionnaire');
        $postedData = [
            'full_name' => 'Nouveau Nom',
            'email' => 'Nouveau@Example.test',
            'role' => 'administrateur',
        ];

        $this->users->updateProfile($userId, $postedData['full_name'], $postedData['email']);

        $user = $this->users->findById($userId);
        self::assertSame('Nouveau Nom', $user['full_name']);
        self::assertSame('nouveau@example.test', $user['email']);
        self::assertSame('gestionnaire', $user['role']);
        self::assertTrue($this->users->emailExists('nouveau@example.test'));
        self::assertFalse($this->users->emailExists('NOUVEAU@example.test', $userId));
        $otherUserId = $this->createUser('Autre employé', 'duplicate@example.test');
        self::assertTrue($this->users->emailExists('Duplicate@Example.test', $userId));
        self::assertNotSame($userId, $otherUserId);
    }

    public function testPasswordChangeRejectsIncorrectCurrentPassword(): void
    {
        $userId = $this->createUser('Employé', 'employee@example.test');
        $originalHash = $this->passwordHash($userId);

        self::assertFalse($this->users->changePassword($userId, 'incorrect', 'NewPassword123'));
        self::assertSame($originalHash, $this->passwordHash($userId));
    }

    public function testPasswordChangeAcceptsCorrectCurrentPassword(): void
    {
        $userId = $this->createUser('Employé', 'employee@example.test');
        $this->db->prepare(
            'UPDATE users SET reset_token = ?, reset_expires_at = ? WHERE id = ?'
        )->execute(['old-token', '2026-12-10 12:00:00', $userId]);

        self::assertTrue($this->users->changePassword($userId, 'CurrentPassword123', 'NewPassword123'));

        $newHash = $this->passwordHash($userId);
        self::assertFalse(password_verify('CurrentPassword123', $newHash));
        self::assertTrue(password_verify('NewPassword123', $newHash));

        $user = $this->users->findByEmailWithAuth('employee@example.test');
        self::assertNull($user['reset_token']);
        self::assertNull($user['reset_expires_at']);
    }

    public function testPasswordResetTokenIsHashedAndCanOnlyBeUsedOnce(): void
    {
        $userId = $this->createUser('Employé', 'employee@example.test');
        $token = $this->users->createPasswordResetToken($userId);
        $user = $this->users->findByEmailWithAuth('employee@example.test');

        self::assertNotSame($token, $user['reset_token']);
        self::assertSame(hash('sha256', $token), $user['reset_token']);
        self::assertTrue($this->users->isPasswordResetTokenValid($token));
        self::assertTrue($this->users->resetPasswordWithToken($token, 'NewPassword123'));
        self::assertFalse($this->users->isPasswordResetTokenValid($token));
        self::assertFalse($this->users->resetPasswordWithToken($token, 'AnotherPassword123'));

        $updated = $this->users->findByEmailWithAuth('employee@example.test');
        self::assertTrue(password_verify('NewPassword123', $updated['password_hash']));
        self::assertNull($updated['reset_token']);
        self::assertNull($updated['reset_expires_at']);
    }

    public function testExpiredPasswordResetTokenIsRejected(): void
    {
        $userId = $this->createUser('Employé', 'employee@example.test');
        $token = $this->users->createPasswordResetToken($userId);
        $this->db->prepare('UPDATE users SET reset_expires_at = ? WHERE id = ?')
            ->execute(['2000-01-01 00:00:00', $userId]);

        self::assertFalse($this->users->isPasswordResetTokenValid($token));
        self::assertFalse($this->users->resetPasswordWithToken($token, 'NewPassword123'));
    }

    public function testPasswordResetRequestsAreLimitedByEmailAndIp(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->users->recordPasswordResetRequest('employee@example.test', '127.0.0.1');
        }

        self::assertTrue($this->users->isPasswordResetRateLimited('employee@example.test', '127.0.0.1'));
        self::assertFalse($this->users->isPasswordResetRateLimited('other@example.test', '127.0.0.2'));

        for ($i = 0; $i < 10; $i++) {
            $this->users->recordPasswordResetRequest('person' . $i . '@example.test', '127.0.0.3');
        }
        self::assertTrue($this->users->isPasswordResetRateLimited('another@example.test', '127.0.0.3'));
    }

    public function testPasswordResetMailerWritesLinkToPrivateDevelopmentFile(): void
    {
        $directory = sys_get_temp_dir() . '/mbala_reset_mail_' . bin2hex(random_bytes(6));
        $filePath = $directory . '/password-reset-links.log';
        $token = str_repeat('a', 64);

        try {
            self::assertTrue((new PasswordResetMailer($filePath))->sendLink('employee@example.test', $token));
            $contents = file_get_contents($filePath);

            self::assertIsString($contents);
            self::assertStringContainsString('employee@example.test', $contents);
            self::assertStringContainsString('/mot-de-passe-reinitialiser?token=' . $token, $contents);
            if (PHP_OS_FAMILY !== 'Windows') {
                self::assertSame(0600, fileperms($filePath) & 0777);
            }
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testProfileSessionSyncPreservesAuthenticationAndRole(): void
    {
        $originalSession = $_SESSION ?? null;
        $_SESSION = [
            'user' => [
                'id' => 17,
                'full_name' => 'Ancien nom',
                'email' => 'old@example.test',
                'role' => 'gestionnaire',
            ],
            'csrf_marker' => 'preserve-me',
        ];

        try {
            Session::syncUserProfile('Nouveau nom', 'new@example.test');

            self::assertSame(17, $_SESSION['user']['id']);
            self::assertSame('gestionnaire', $_SESSION['user']['role']);
            self::assertSame('Nouveau nom', $_SESSION['user']['full_name']);
            self::assertSame('new@example.test', $_SESSION['user']['email']);
            self::assertSame('preserve-me', $_SESSION['csrf_marker']);
        } finally {
            if ($originalSession === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $originalSession;
            }
        }
    }

    private function createUser(string $name, string $email, string $role = 'utilisateur'): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, password_hash('CurrentPassword123', PASSWORD_DEFAULT), $role]);

        return (int)$this->db->lastInsertId();
    }

    private function passwordHash(int $userId): string
    {
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);

        return (string)$stmt->fetchColumn();
    }
}
