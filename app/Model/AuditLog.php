<?php

declare(strict_types=1);

namespace App\Model;

class AuditLog extends BaseModel
{
    public function log(?int $userId, string $action, string $entityType, ?int $entityId = null, ?string $details = null): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $stmt = $this->db->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, $entityType, $entityId, $details, $ip]);
    }

    public function paginate(int $page = 1, int $perPage = 20): array
    {
        $offset = ($page - 1) * $perPage;
        $total = (int)$this->db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();

        $stmt = $this->db->prepare(
            'SELECT a.*, u.full_name AS user_name, u.email AS user_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $perPage, \PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }
}
