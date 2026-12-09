<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDOException;

class Category extends BaseModel
{
    public function allActive(): array
    {
        return $this->db->query(
            'SELECT c.id, c.name, c.description, c.created_at, c.updated_at,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS linked_product_count
             FROM categories c
             WHERE c.deleted_at IS NULL
             ORDER BY c.name ASC, c.id ASC'
        )->fetchAll();
    }

    public function findActiveById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, description, created_at, updated_at
             FROM categories
             WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$id]);
        $category = $stmt->fetch();

        return $category ?: null;
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM categories WHERE name = ? AND deleted_at IS NULL';
        $params = [$name];
        if ($exceptId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $exceptId;
        }

        $stmt = $this->db->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $name, ?string $description): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO categories (name, description, created_at, updated_at)
             VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
        );
        $stmt->execute([$name, $description]);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, string $name, ?string $description): void
    {
        $stmt = $this->db->prepare(
            'UPDATE categories
             SET name = ?, description = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$name, $description, $id]);
    }

    public function allTrashed(): array
    {
        return $this->db->query(
            'SELECT c.id, c.name, c.description, c.deleted_at,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS linked_product_count
             FROM categories c
             WHERE c.deleted_at IS NOT NULL
             ORDER BY c.deleted_at DESC, c.id DESC'
        )->fetchAll();
    }

    public function findTrashedById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.id, c.name, c.description, c.deleted_at,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS linked_product_count
             FROM categories c
             WHERE c.id = ? AND c.deleted_at IS NOT NULL'
        );
        $stmt->execute([$id]);
        $category = $stmt->fetch();

        return $category ?: null;
    }

    public function softDelete(int $id): void
    {
        if ($this->hasProducts($id)) {
            throw new DomainException(
                'Cette catégorie contient des produits liés. Déplacez ou archivez ces produits avant de la mettre à la corbeille.'
            );
        }

        $stmt = $this->db->prepare(
            'UPDATE categories
             SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Cette catégorie est introuvable ou déjà dans la corbeille.');
        }
    }

    public function restore(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE categories
             SET deleted_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NOT NULL'
        );
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Cette catégorie est introuvable dans la corbeille.');
        }
    }

    public function hardDelete(int $id): void
    {
        $category = $this->findTrashedById($id);
        if (!$category) {
            throw new DomainException('Seules les catégories présentes dans la corbeille peuvent être supprimées définitivement.');
        }
        if ((int) $category['linked_product_count'] > 0) {
            throw new DomainException(
                'Cette catégorie est encore référencée par des produits. Elle reste dans la corbeille pour préserver les relations.'
            );
        }

        try {
            $stmt = $this->db->prepare('DELETE FROM categories WHERE id = ? AND deleted_at IS NOT NULL');
            $stmt->execute([$id]);
        } catch (PDOException $e) {
            throw new DomainException(
                'Cette catégorie est encore liée à des données et ne peut pas être supprimée définitivement.',
                0,
                $e
            );
        }
    }

    private function hasProducts(int $categoryId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM products WHERE category_id = ? LIMIT 1');
        $stmt->execute([$categoryId]);

        return $stmt->fetchColumn() !== false;
    }
}
