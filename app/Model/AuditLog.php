<?php

declare(strict_types=1);

namespace App\Model;

class AuditLog extends BaseModel
{
    public function log(?int $userId, string $action, string $entityType, ?int $entityId = null, ?string $details = null): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $details = self::sanitizeDetails($details);
        $stmt = $this->db->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, $entityType, $entityId, $details, $ip]);
    }

    public function paginate(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $conditions = [];
        $params = [];

        if (($filters['action'] ?? '') !== '') {
            $conditions[] = 'a.action = :action';
            $params[':action'] = (string)$filters['action'];
        }
        if (($filters['user_id'] ?? '') === 'unknown') {
            $conditions[] = 'a.user_id IS NULL';
        } elseif (filter_var($filters['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
            $conditions[] = 'a.user_id = :user_id';
            $params[':user_id'] = (int)$filters['user_id'];
        }
        if (($filters['date_from'] ?? '') !== '') {
            $conditions[] = 'a.created_at >= :date_from';
            $params[':date_from'] = (string)$filters['date_from'] . ' 00:00:00';
        }
        if (($filters['date_to'] ?? '') !== '') {
            $conditions[] = 'a.created_at < :date_to';
            $params[':date_to'] = date('Y-m-d', strtotime((string)$filters['date_to'] . ' +1 day')) . ' 00:00:00';
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $countStmt = $this->db->prepare('SELECT COUNT(*) FROM audit_logs a' . $where);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            'SELECT a.*, u.full_name AS user_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             ' . $where . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['details'] = self::sanitizeDetails($item['details'] ?? null);
        }
        unset($item);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public function availableActions(): array
    {
        return $this->db->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function availableUsers(): array
    {
        return $this->db->query('SELECT id, full_name FROM users ORDER BY full_name ASC')->fetchAll();
    }

    private static function sanitizeDetails(?string $details): ?string
    {
        if ($details === null) {
            return null;
        }

        $patterns = [
            '/((?:password(?:_hash)?|passwd|mot de passe|reset_token|verification_token|token|jeton)(?:\s+généré)?\s*[:=]\s*)[^,;\r\n]+/iu' => '$1[masqué]',
            '/((?:https?:\/\/|\/)[^\s]*[?&](?:reset_token|verification_token|token)=)[^&\s]+/iu' => '$1[masqué]',
        ];
        $sanitized = preg_replace(array_keys($patterns), array_values($patterns), $details);

        return is_string($sanitized) ? $sanitized : '[détails masqués]';
    }
}
