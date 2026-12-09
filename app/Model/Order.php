<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDO;
use Throwable;

class Order extends BaseModel
{
    public const STATUSES = [
        'en_attente' => 'En attente',
        'confirmee' => 'Confirmée',
        'preparee' => 'Préparée',
        'livree' => 'Livrée',
        'annulee' => 'Annulée',
    ];

    public function paginate(
        ?int $onlyUserId = null,
        string $search = '',
        string $status = '',
        string $sort = 'created_at',
        string $dir = 'DESC',
        int $page = 1,
        int $perPage = 10
    ): array {
        $allowedSort = ['reference', 'total_amount', 'status', 'created_at'];
        if (!in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }
        $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $offset = ($page - 1) * $perPage;

        $conditions = [];
        $params = [];

        if ($onlyUserId !== null) {
            $conditions[] = 'o.user_id = :uid';
            $params[':uid'] = $onlyUserId;
        }
        if ($search !== '') {
            $conditions[] = '(o.reference LIKE :q OR c.full_name LIKE :q OR c.phone LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }
        if ($status !== '' && array_key_exists($status, self::STATUSES)) {
            $conditions[] = 'o.status = :status';
            $params[':status'] = $status;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM orders o JOIN customers c ON c.id = o.customer_id {$where}"
        );
        foreach ($params as $k => $v) {
            $countStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT o.*, c.full_name AS customer_name, c.phone AS customer_phone, u.full_name AS employee_name
                FROM orders o
                JOIN customers c ON c.id = o.customer_id
                JOIN users u ON u.id = o.user_id
                {$where}
                ORDER BY o.{$sort} {$dir}
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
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

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT o.*, c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                    c.address AS customer_address, u.full_name AS employee_name
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             JOIN users u ON u.id = o.user_id
             WHERE o.id = ?'
        );
        $stmt->execute([$id]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }

        $itemsStmt = $this->db->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
        $itemsStmt->execute([$id]);
        $order['items'] = $itemsStmt->fetchAll();

        return $order;
    }

    public function findByCustomerId(int $customerId): array
    {
        $stmt = $this->db->prepare(
            'SELECT o.*, u.full_name AS employee_name
             FROM orders o
             JOIN users u ON u.id = o.user_id
             WHERE o.customer_id = ?
             ORDER BY o.created_at DESC'
        );
        $stmt->execute([$customerId]);
        return $stmt->fetchAll();
    }

    /**
     * Création atomique d'une commande et décrémentation des stocks (RG-05, RG-06, RG-07, RG-08)
     *
     * @param array<int, array{product_id: int, quantity: int}> $lines
     */
    public function createOrderAtomic(int $customerId, int $userId, array $lines, string $notes = ''): int
    {
        if (empty($lines)) {
            throw new DomainException('La commande doit contenir au moins un article.');
        }

        // Fusionner d'éventuelles lignes en double sur le même produit
        $aggregated = [];
        foreach ($lines as $line) {
            $pid = (int)($line['product_id'] ?? 0);
            $qty = (int)($line['quantity'] ?? 0);
            if ($pid <= 0 || $qty <= 0) {
                throw new DomainException('Chaque quantité commandée doit être un entier strictement supérieur à zéro.');
            }
            $aggregated[$pid] = ($aggregated[$pid] ?? 0) + $qty;
        }

        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $custStmt = $this->db->prepare('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL');
            $custStmt->execute([$customerId]);
            if (!$custStmt->fetch()) {
                throw new DomainException('Le client sélectionné est introuvable ou archivé.');
            }

            $prodStmt = $this->db->prepare(
                'SELECT * FROM products WHERE id = ? AND deleted_at IS NULL'
            );
            $decStockStmt = $this->db->prepare('UPDATE products SET stock = stock - ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND stock >= ?');

            $totalAmount = 0.0;
            $preparedLines = [];

            foreach ($aggregated as $productId => $qty) {
                $prodStmt->execute([$productId]);
                $product = $prodStmt->fetch();

                if (!$product || (int)$product['is_archived'] === 1) {
                    throw new DomainException("Un produit sélectionné n'est plus disponible.");
                }
                if ((int)$product['stock'] < $qty) {
                    throw new DomainException("Stock insuffisant pour « {$product['name']} ({$product['size']}) » (disponible : {$product['stock']}).");
                }

                $unitPrice = (float)$product['price'];
                $subtotal = round($unitPrice * $qty, 2);
                $totalAmount += $subtotal;

                $preparedLines[] = [
                    'product_id' => $productId,
                    'name' => $product['name'],
                    'size' => $product['size'],
                    'color' => $product['color'],
                    'unit_price' => $unitPrice,
                    'quantity' => $qty,
                    'subtotal' => $subtotal,
                ];
            }

            $reference = 'CMD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $orderStmt = $this->db->prepare(
                'INSERT INTO orders (reference, customer_id, user_id, status, total_amount, notes) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $orderStmt->execute([
                $reference,
                $customerId,
                $userId,
                'en_attente',
                $totalAmount,
                $notes !== '' ? $notes : null,
            ]);
            $orderId = (int)$this->db->lastInsertId();

            $lineStmt = $this->db->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name_snapshot, size_snapshot, color_snapshot, unit_price, quantity, subtotal)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($preparedLines as $item) {
                $decStockStmt->execute([$item['quantity'], $item['product_id'], $item['quantity']]);
                if ($decStockStmt->rowCount() !== 1) {
                    throw new DomainException("Conflit de stock détecté sur l'article « {$item['name']} ».");
                }
                $lineStmt->execute([
                    $orderId,
                    $item['product_id'],
                    $item['name'],
                    $item['size'],
                    $item['color'],
                    $item['unit_price'],
                    $item['quantity'],
                    $item['subtotal'],
                ]);
            }

            $this->db->exec('COMMIT');
            return $orderId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    /**
     * Annulation atomique d'une commande 'en_attente' et restitution du stock une seule fois (RG-09)
     */
    public function cancelOrderAtomic(int $orderId): void
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $stmt = $this->db->prepare('SELECT id, status FROM orders WHERE id = ?');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();

            if (!$order) {
                throw new DomainException('Commande introuvable.');
            }
            if ($order['status'] !== 'en_attente') {
                throw new DomainException('Seule une commande « En attente » peut être annulée.');
            }

            $updateOrder = $this->db->prepare(
                "UPDATE orders SET status = 'annulee', cancelled_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'en_attente'"
            );
            $updateOrder->execute([$orderId]);

            if ($updateOrder->rowCount() !== 1) {
                throw new DomainException('Cette commande a déjà été traitée ou annulée.');
            }

            $itemsStmt = $this->db->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ?');
            $itemsStmt->execute([$orderId]);
            $items = $itemsStmt->fetchAll();

            $restoreStock = $this->db->prepare('UPDATE products SET stock = stock + ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            foreach ($items as $item) {
                $restoreStock->execute([(int)$item['quantity'], (int)$item['product_id']]);
            }

            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    public function updateStatus(int $orderId, string $newStatus): void
    {
        if (!array_key_exists($newStatus, self::STATUSES) || $newStatus === 'annulee') {
            throw new DomainException('Statut invalide. Utilisez l’action dédiée pour annuler une commande.');
        }

        $stmt = $this->db->prepare('SELECT status FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $current = $stmt->fetchColumn();

        if (!$current) {
            throw new DomainException('Commande introuvable.');
        }
        if ($current === 'annulee') {
            throw new DomainException('Une commande annulée ne peut plus changer de statut.');
        }

        $upd = $this->db->prepare('UPDATE orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $upd->execute([$newStatus, $orderId]);
    }
}
