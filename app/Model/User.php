<?php

declare(strict_types=1);

namespace App\Model;

class User extends BaseModel
{
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, full_name, email, email_verified_at, pending_email,
                    email_verification_token_hash, email_verification_expires_at,
                    role, is_active, created_at, updated_at
             FROM users WHERE id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByEmailWithAuth(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([mb_strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByPendingEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE LOWER(pending_email) = ?'
        );
        $stmt->execute([mb_strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function emailExists(string $email, ?int $exceptUserId = null): bool
    {
        $sql = 'SELECT 1 FROM users WHERE LOWER(email) = ?';
        $params = [mb_strtolower(trim($email))];
        if ($exceptUserId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $exceptUserId;
        }

        $stmt = $this->db->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $fullName, string $email, string $plainPassword): int
    {
        // RG-01 & RG-03 : hachage obligatoire, rôle forcé à 'utilisateur'
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->execute([$fullName, mb_strtolower(trim($email)), $hash, 'utilisateur']);
        return (int)$this->db->lastInsertId();
    }

    public function createEmailVerificationToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expires = gmdate('Y-m-d H:i:s', time() + 3600);
        $stmt = $this->db->prepare(
            'UPDATE users
             SET email_verification_token_hash = ?, email_verification_expires_at = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND email_verified_at IS NULL'
        );
        $stmt->execute([$tokenHash, $expires, $userId]);

        if ($stmt->rowCount() !== 1) {
            throw new \DomainException('Ce compte est déjà vérifié.');
        }

        return $token;
    }

    public function requestEmailChange(int $userId, string $fullName, string $pendingEmail): string
    {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expires = gmdate('Y-m-d H:i:s', time() + 3600);

        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $stmt = $this->db->prepare(
                'UPDATE users
                 SET full_name = ?, pending_email = ?, email_verification_token_hash = ?,
                     email_verification_expires_at = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND email_verified_at IS NOT NULL'
            );
            $stmt->execute([$fullName, $pendingEmail, $tokenHash, $expires, $userId]);
            if ($stmt->rowCount() !== 1) {
                throw new \DomainException('Votre adresse actuelle doit être vérifiée avant tout changement.');
            }
            $this->db->exec('COMMIT');
            return $token;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function confirmEmail(string $token): ?array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/i', $token)) {
            return null;
        }

        $tokenHash = hash('sha256', $token);
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $select = $this->db->prepare(
                'SELECT id, email, pending_email
                 FROM users
                 WHERE email_verification_token_hash = ?
                   AND email_verification_expires_at > CURRENT_TIMESTAMP'
            );
            $select->execute([$tokenHash]);
            $user = $select->fetch();
            if (!$user) {
                $this->db->exec('ROLLBACK');
                return null;
            }

            $pendingEmail = $user['pending_email'];
            $update = $this->db->prepare(
                'UPDATE users
                 SET email = CASE WHEN pending_email IS NULL THEN email ELSE pending_email END,
                     pending_email = NULL,
                     email_verified_at = CURRENT_TIMESTAMP,
                     email_verification_token_hash = NULL,
                     email_verification_expires_at = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND email_verification_token_hash = ?'
            );
            $update->execute([(int)$user['id'], $tokenHash]);
            if ($update->rowCount() !== 1) {
                throw new \DomainException('Ce lien de vérification ne peut plus être utilisé.');
            }

            $this->db->exec('COMMIT');
            return [
                'id' => (int)$user['id'],
                'email' => $pendingEmail !== null ? (string)$pendingEmail : (string)$user['email'],
            ];
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function clearEmailVerificationToken(int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users
             SET email_verification_token_hash = NULL, email_verification_expires_at = NULL
             WHERE id = ?'
        );
        $stmt->execute([$userId]);
    }

    public function clearPendingEmail(int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users
             SET pending_email = NULL,
                 email_verification_token_hash = NULL,
                 email_verification_expires_at = NULL
             WHERE id = ?'
        );
        $stmt->execute([$userId]);
    }

    public function pendingEmailExists(string $email, ?int $exceptUserId = null): bool
    {
        $sql = 'SELECT 1 FROM users WHERE LOWER(pending_email) = ?';
        $params = [mb_strtolower(trim($email))];
        if ($exceptUserId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $exceptUserId;
        }

        $stmt = $this->db->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    public function isEmailVerificationRateLimited(string $email, string $ipAddress): bool
    {
        $windowStart = gmdate('Y-m-d H:i:s', time() - 900);
        $emailHash = hash('sha256', mb_strtolower(trim($email)));
        $ipHash = hash('sha256', $ipAddress);

        $emailStmt = $this->db->prepare(
            'SELECT COUNT(*) FROM email_verification_requests WHERE email_hash = ? AND requested_at >= ?'
        );
        $emailStmt->execute([$emailHash, $windowStart]);
        if ((int)$emailStmt->fetchColumn() >= 3) {
            return true;
        }

        $ipStmt = $this->db->prepare(
            'SELECT COUNT(*) FROM email_verification_requests WHERE ip_hash = ? AND requested_at >= ?'
        );
        $ipStmt->execute([$ipHash, $windowStart]);

        return (int)$ipStmt->fetchColumn() >= 10;
    }

    public function recordEmailVerificationRequest(string $email, string $ipAddress): void
    {
        $dayStart = gmdate('Y-m-d H:i:s', time() - 86400);
        $this->db->prepare(
            'DELETE FROM email_verification_requests WHERE requested_at < ?'
        )->execute([$dayStart]);

        $stmt = $this->db->prepare(
            'INSERT INTO email_verification_requests (email_hash, ip_hash, requested_at)
             VALUES (?, ?, CURRENT_TIMESTAMP)'
        );
        $stmt->execute([
            hash('sha256', mb_strtolower(trim($email))),
            hash('sha256', $ipAddress),
        ]);
    }

    public function recordFailedLogin(int $userId, int $currentAttempts): void
    {
        $attempts = $currentAttempts + 1;
        $lockedUntil = null;
        if ($attempts >= 5) {
            $lockedUntil = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        }
        $stmt = $this->db->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?');
        $stmt->execute([$attempts, $lockedUntil, $userId]);
    }

    public function resetLoginAttempts(int $userId): void
    {
        $stmt = $this->db->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?');
        $stmt->execute([$userId]);
    }

    public function updateProfile(int $userId, string $fullName, string $email): void
    {
        $stmt = $this->db->prepare('UPDATE users SET full_name = ?, email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$fullName, mb_strtolower(trim($email)), $userId]);
    }

    public function updatePassword(int $userId, string $newPlainPassword): void
    {
        $hash = password_hash($newPlainPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$hash, $userId]);
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): bool
    {
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $currentHash = $stmt->fetchColumn();

        if (!is_string($currentHash) || !password_verify($currentPassword, $currentHash)) {
            return false;
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $update = $this->db->prepare(
            'UPDATE users
             SET password_hash = ?, reset_token = NULL, reset_expires_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND password_hash = ?'
        );
        $update->execute([$newHash, $userId, $currentHash]);

        return $update->rowCount() === 1;
    }

    public function all(): array
    {
        return $this->db->query('SELECT id, full_name, email, role, is_active, created_at FROM users ORDER BY created_at DESC')->fetchAll();
    }

    public function updateRole(int $userId, string $role): void
    {
        $stmt = $this->db->prepare('UPDATE users SET role = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$role, $userId]);
    }

    public function setActive(int $userId, int $isActive): void
    {
        $stmt = $this->db->prepare('UPDATE users SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$isActive, $userId]);
    }

    public function createPasswordResetToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expires = gmdate('Y-m-d H:i:s', time() + 3600);
        $stmt = $this->db->prepare('UPDATE users SET reset_token = ?, reset_expires_at = ? WHERE id = ?');
        $stmt->execute([$tokenHash, $expires, $userId]);
        return $token;
    }

    public function isPasswordResetTokenValid(string $token): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/i', $token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $stmt = $this->db->prepare(
            'SELECT reset_token FROM users WHERE reset_token = ? AND reset_expires_at > CURRENT_TIMESTAMP'
        );
        $stmt->execute([$tokenHash]);
        $storedHash = $stmt->fetchColumn();

        return is_string($storedHash) && hash_equals($storedHash, $tokenHash);
    }

    public function resetPasswordWithToken(string $token, string $newPlainPassword): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/i', $token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $passwordHash = password_hash($newPlainPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare(
            'UPDATE users
             SET password_hash = ?, reset_token = NULL, reset_expires_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE reset_token = ? AND reset_expires_at > CURRENT_TIMESTAMP'
        );
        $stmt->execute([$passwordHash, $tokenHash]);

        return $stmt->rowCount() === 1;
    }

    public function clearPasswordResetToken(int $userId): void
    {
        $stmt = $this->db->prepare('UPDATE users SET reset_token = NULL, reset_expires_at = NULL WHERE id = ?');
        $stmt->execute([$userId]);
    }

    public function isPasswordResetRateLimited(string $email, string $ipAddress): bool
    {
        $windowStart = gmdate('Y-m-d H:i:s', time() - 900);
        $emailHash = hash('sha256', mb_strtolower(trim($email)));
        $ipHash = hash('sha256', $ipAddress);

        $emailStmt = $this->db->prepare(
            'SELECT COUNT(*) FROM password_reset_requests WHERE email_hash = ? AND requested_at >= ?'
        );
        $emailStmt->execute([$emailHash, $windowStart]);
        if ((int)$emailStmt->fetchColumn() >= 3) {
            return true;
        }

        $ipStmt = $this->db->prepare(
            'SELECT COUNT(*) FROM password_reset_requests WHERE ip_hash = ? AND requested_at >= ?'
        );
        $ipStmt->execute([$ipHash, $windowStart]);

        return (int)$ipStmt->fetchColumn() >= 10;
    }

    public function recordPasswordResetRequest(string $email, string $ipAddress): void
    {
        $dayStart = gmdate('Y-m-d H:i:s', time() - 86400);
        $this->db->prepare('DELETE FROM password_reset_requests WHERE requested_at < ?')->execute([$dayStart]);

        $stmt = $this->db->prepare(
            'INSERT INTO password_reset_requests (email_hash, ip_hash, requested_at) VALUES (?, ?, CURRENT_TIMESTAMP)'
        );
        $stmt->execute([
            hash('sha256', mb_strtolower(trim($email))),
            hash('sha256', $ipAddress),
        ]);
    }
}
