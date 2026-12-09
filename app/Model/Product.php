<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDOException;

class Product extends BaseModel
{
    private const SELECT_WITH_CATEGORY = '
        SELECT p.*, c.name AS category_name
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
    ';

    public function allActive(
        string $search = '',
        ?int $categoryId = null,
        string $sort = 'name',
        string $direction = 'asc'
    ): array
    {
        $sortColumns = [
            'name' => 'p.name',
            'price' => 'p.price',
            'created_at' => 'p.created_at',
            'id' => 'p.id',
            'category' => 'c.name',
        ];
        $orderBy = $sortColumns[$sort] ?? $sortColumns['name'];
        $orderDirection = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';

        $conditions = [
            'p.is_archived = 0',
            'p.deleted_at IS NULL',
            'c.deleted_at IS NULL',
        ];
        $params = [];

        if ($search !== '') {
            $conditions[] = '(p.name LIKE :search ESCAPE \'!\''
                . ' OR p.sku LIKE :search ESCAPE \'!\''
                . ' OR p.description LIKE :search ESCAPE \'!\''
                . ' OR p.size LIKE :search ESCAPE \'!\''
                . ' OR p.color LIKE :search ESCAPE \'!\')';
            $escapedSearch = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $params[':search'] = '%' . $escapedSearch . '%';
        }

        if ($categoryId !== null && $categoryId > 0) {
            $conditions[] = 'p.category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }

        $sql = self::SELECT_WITH_CATEGORY
            . ' WHERE ' . implode(' AND ', $conditions)
            . " ORDER BY {$orderBy} {$orderDirection}, p.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function findActiveById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            self::SELECT_WITH_CATEGORY . '
             WHERE p.id = ?
               AND p.is_archived = 0
               AND p.deleted_at IS NULL
               AND c.deleted_at IS NULL'
        );
        $stmt->execute([$id]);
        $product = $stmt->fetch();

        return $product ?: null;
    }

    public function allTrashed(): array
    {
        return $this->db->query(
            'SELECT p.*, c.name AS category_name,
                    (SELECT COUNT(*) FROM order_items oi WHERE oi.product_id = p.id) AS order_item_count
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             WHERE p.deleted_at IS NOT NULL
             ORDER BY p.deleted_at DESC, p.id DESC'
        )->fetchAll();
    }

    public function findTrashedById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, c.name AS category_name,
                    (SELECT COUNT(*) FROM order_items oi WHERE oi.product_id = p.id) AS order_item_count
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             WHERE p.id = ? AND p.deleted_at IS NOT NULL'
        );
        $stmt->execute([$id]);
        $product = $stmt->fetch();

        return $product ?: null;
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE products
             SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Ce produit est introuvable ou déjà dans la corbeille.');
        }
    }

    private function hasVariants(int $productId): bool
    {
        $table = $this->db->query(
            "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'product_variants'"
        )->fetchColumn();
        if ($table === false) {
            return false;
        }

        $stmt = $this->db->prepare('SELECT 1 FROM product_variants WHERE product_id = ? LIMIT 1');
        $stmt->execute([$productId]);

        return $stmt->fetchColumn() !== false;
    }

    public function restore(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE products
             SET deleted_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NOT NULL'
        );
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Ce produit est introuvable dans la corbeille.');
        }
    }

    public function hardDelete(int $id): void
    {
        $product = $this->findTrashedById($id);
        if (!$product) {
            throw new DomainException('Seuls les produits présents dans la corbeille peuvent être supprimés définitivement.');
        }
        if ((int) $product['order_item_count'] > 0) {
            throw new DomainException(
                'Ce produit est lié à des commandes. Il reste dans la corbeille pour préserver leur historique.'
            );
        }
        if ($this->hasVariants($id)) {
            throw new DomainException(
                'Ce produit possède des variantes. Supprimez ou réaffectez ces données avant toute suppression définitive.'
            );
        }

        try {
            $stmt = $this->db->prepare('DELETE FROM products WHERE id = ? AND deleted_at IS NOT NULL');
            $stmt->execute([$id]);
        } catch (PDOException $e) {
            throw new DomainException(
                'Ce produit est encore lié à des données et ne peut pas être supprimé définitivement.',
                0,
                $e
            );
        }
    }

    public function skuExists(string $sku, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM products WHERE sku = ? AND deleted_at IS NULL';
        $params = [$sku];
        if ($exceptId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $exceptId;
        }

        $stmt = $this->db->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO products
                (category_id, sku, name, description, size, color, price, stock)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['category_id'],
            $data['sku'],
            $data['name'],
            $data['description'],
            $data['size'],
            $data['color'],
            $data['price'],
            $data['stock'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->db->prepare(
            'UPDATE products
             SET category_id = ?, sku = ?, name = ?, description = ?, size = ?,
                 color = ?, price = ?, stock = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND is_archived = 0 AND deleted_at IS NULL'
        );
        $stmt->execute([
            $data['category_id'],
            $data['sku'],
            $data['name'],
            $data['description'],
            $data['size'],
            $data['color'],
            $data['price'],
            $data['stock'],
            $id,
        ]);
    }
}
