<?php

declare(strict_types=1);

namespace App\Model;

use PDO;

class Customer extends BaseModel
{
    public function paginate(string $search = '', string $sort = 'created_at', string $dir = 'DESC', int $page = 1, int $perPage = 10): array
    {
        $allowedSort = ['full_name', 'phone', 'email', 'created_at'];
        if (!in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }
        $dir = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        $offset = ($page - 1) * $perPage;

        $where = 'WHERE c.deleted_at IS NULL';
        $params = [];
        if ($search !== '') {
            $where .= ' AND (c.full_name LIKE :q OR c.phone LIKE :q OR c.email LIKE :q OR c.address LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM customers c {$where}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT c.*, COUNT(o.id) AS orders_count, COALESCE(SUM(CASE WHEN o.status != 'annulee' THEN o.total_amount ELSE 0 END), 0) AS total_spent
                FROM customers c
                LEFT JOIN orders o ON o.customer_id = c.id AND o.deleted_at IS NULL
                {$where}
                GROUP BY c.id
                ORDER BY c.{$sort} {$dir}
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public function findActiveById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function allActive(): array
    {
        return $this->db->query('SELECT id, full_name, phone FROM customers WHERE deleted_at IS NULL ORDER BY full_name ASC')->fetchAll();
    }

    public function allDeleted(): array
    {
        return $this->db->query('SELECT * FROM customers WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC')->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO customers (full_name, phone, email, address, notes) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['full_name'],
            $data['phone'],
            $data['email'] !== '' ? $data['email'] : null,
            $data['address'] !== '' ? $data['address'] : null,
            $data['notes'] !== '' ? $data['notes'] : null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->db->prepare(
            'UPDATE customers SET full_name = ?, phone = ?, email = ?, address = ?, notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([
            $data['full_name'],
            $data['phone'],
            $data['email'] !== '' ? $data['email'] : null,
            $data['address'] !== '' ? $data['address'] : null,
            $data['notes'] !== '' ? $data['notes'] : null,
            $id,
        ]);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE customers SET deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
    }

    public function restore(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE customers SET deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$id]);
    }
}
