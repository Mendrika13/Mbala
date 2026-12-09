<?php

declare(strict_types=1);

namespace App\Model;

class User extends BaseModel
{
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, full_name, email, role, is_active, created_at, updated_at FROM users WHERE id = ?');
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
        $token = bin2hex(random_bytes(24));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        $stmt = $this->db->prepare('UPDATE users SET reset_token = ?, reset_expires_at = ? WHERE id = ?');
        $stmt->execute([$token, $expires, $userId]);
        return $token;
    }
}
