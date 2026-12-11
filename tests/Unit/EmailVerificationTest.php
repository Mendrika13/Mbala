<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\User;
use App\Utils\EmailVerificationMailer;
use PDO;
use PHPUnit\Framework\TestCase;

class EmailVerificationTest extends TestCase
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
                role TEXT NOT NULL DEFAULT "utilisateur",
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec(
            'CREATE TABLE email_verification_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email_hash TEXT NOT NULL,
                ip_hash TEXT NOT NULL,
                requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->users = new User($this->db);
    }

    public function testConfirmationStoresOnlyHashAndCanBeUsedOnce(): void
    {
        $userId = $this->createUser();
        $token = $this->users->createEmailVerificationToken($userId);
        $storedHash = $this->db->query(
            'SELECT email_verification_token_hash FROM users WHERE id = 1'
        )->fetchColumn();

        self::assertSame(hash('sha256', $token), $storedHash);
        self::assertNotNull($this->users->confirmEmail($token));
        self::assertNull($this->users->confirmEmail($token));

        $user = $this->users->findByEmailWithAuth('user@example.test');
        self::assertNotNull($user['email_verified_at']);
        self::assertNull($user['email_verification_token_hash']);
    }

    public function testInvalidTokenIsRejected(): void
    {
        self::assertNull($this->users->confirmEmail('not-a-valid-token'));
        self::assertNull($this->users->confirmEmail(str_repeat('z', 64)));
    }

    public function testNewAccountStartsUnverified(): void
    {
        $userId = $this->users->create(
            'Nouvel utilisateur',
            'new@example.test',
            'CurrentPassword123'
        );
        $user = $this->users->findByEmailWithAuth('new@example.test');

        self::assertSame($userId, (int)$user['id']);
        self::assertNull($user['email_verified_at']);
        self::assertSame('utilisateur', $user['role']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $userId = $this->createUser();
        $token = $this->users->createEmailVerificationToken($userId);
        $this->db->exec(
            "UPDATE users SET email_verification_expires_at = '2000-01-01 00:00:00' WHERE id = 1"
        );

        self::assertNull($this->users->confirmEmail($token));
    }

    public function testPendingEmailIsAppliedOnlyAfterConfirmation(): void
    {
        $userId = $this->createUser();
        $this->db->exec(
            "UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE id = {$userId}"
        );
        $token = $this->users->requestEmailChange(
            $userId,
            'Nouvel utilisateur',
            'pending@example.test'
        );

        $pending = $this->users->findById($userId);
        self::assertSame('user@example.test', $pending['email']);
        self::assertSame('pending@example.test', $pending['pending_email']);
        self::assertSame(hash('sha256', $token), $pending['email_verification_token_hash']);

        $confirmed = $this->users->confirmEmail($token);
        self::assertSame('pending@example.test', $confirmed['email']);

        $updated = $this->users->findById($userId);
        self::assertSame('pending@example.test', $updated['email']);
        self::assertNull($updated['pending_email']);
        self::assertNull($updated['email_verification_token_hash']);
    }

    public function testPendingEmailCanBeFoundForNeutralResend(): void
    {
        $userId = $this->createUser();
        $this->db->exec(
            "UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE id = {$userId}"
        );
        $this->users->requestEmailChange(
            $userId,
            'Utilisateur',
            'pending@example.test'
        );

        $found = $this->users->findByPendingEmail('PENDING@example.test');
        self::assertNotNull($found);
        self::assertSame($userId, (int)$found['id']);
    }

    public function testResendRateLimitIsAppliedByEmailAndIp(): void
    {
        $email = 'user@example.test';
        $ip = '127.0.0.1';

        for ($index = 0; $index < 3; $index++) {
            $this->users->recordEmailVerificationRequest($email, $ip);
        }

        self::assertTrue($this->users->isEmailVerificationRateLimited($email, $ip));
        self::assertFalse(
            $this->users->isEmailVerificationRateLimited('other@example.test', '192.0.2.1')
        );

        for ($index = 0; $index < 10; $index++) {
            $this->users->recordEmailVerificationRequest(
                "adresse{$index}@example.test",
                '192.0.2.10'
            );
        }
        self::assertTrue(
            $this->users->isEmailVerificationRateLimited('third@example.test', '192.0.2.10')
        );
    }

    public function testNeutralResendDoesNotRevealAccountState(): void
    {
        $unknownEmail = 'unknown@example.test';
        $verifiedEmail = 'verified@example.test';

        $this->db->exec(
            "INSERT INTO users (full_name, email, email_verified_at, password_hash)
             VALUES ('Utilisateur vérifié', '{$verifiedEmail}', CURRENT_TIMESTAMP, 'hash')"
        );

        self::assertNull($this->users->findByEmailWithAuth($unknownEmail));
        self::assertNull($this->users->findByPendingEmail($unknownEmail));
        self::assertNotNull($this->users->findByEmailWithAuth($verifiedEmail));
        self::assertNull($this->users->findByPendingEmail($verifiedEmail));
    }

    public function testMailerWritesLinkWithoutStoringTokenInDatabase(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'mbala-email-');
        self::assertNotFalse($file);
        $token = bin2hex(random_bytes(32));
        $mailer = new EmailVerificationMailer($file);

        self::assertTrue($mailer->sendLink('user@example.test', $token));
        self::assertStringContainsString('/verifier-email?token=' . $token, (string)file_get_contents($file));

        unlink($file);
    }

    private function createUser(): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (full_name, email, password_hash)
             VALUES (?, ?, ?)'
        );
        $stmt->execute(['Utilisateur', 'user@example.test', 'hash']);

        return (int)$this->db->lastInsertId();
    }
}
