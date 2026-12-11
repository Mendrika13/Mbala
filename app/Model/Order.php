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

        /** Étape suivante autorisée pour chaque statut (un seul sens). */
    public const NEXT_STATUS = [
        'en_attente' => 'confirmee',
        'confirmee' => 'preparee',
        'preparee' => 'livree',
    ];

        public function paginate(
        ?int $onlyUserId = null,
        string $search = '',
        string $status = '',
        string $sort = 'created_at',
        string $dir = 'DESC',
        int $page = 1,
        int $perPage = 10,
        string $dateFrom = '',
        string $dateTo = ''
    ): array {
        $allowedSort = ['reference', 'total_amount', 'status', 'created_at'];
        if (!in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }
        $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $offset = ($page - 1) * $perPage;

        [$where, $params] = $this->buildWhere($onlyUserId, $search, $status, $dateFrom, $dateTo);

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
                ORDER BY o.{$sort} {$dir}, o.id {$dir}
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
             WHERE o.id = ? AND o.deleted_at IS NULL'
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

    public function findDeletedById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT o.*, c.full_name AS customer_name, c.phone AS customer_phone
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             WHERE o.id = ? AND o.deleted_at IS NOT NULL'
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

    public function listDeleted(): array
    {
        return $this->db->query(
            'SELECT o.*, c.full_name AS customer_name
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             WHERE o.deleted_at IS NOT NULL
             ORDER BY o.deleted_at DESC, o.id DESC'
        )->fetchAll();
    }

    public function findByCustomerId(int $customerId): array
    {
        $stmt = $this->db->prepare(
            'SELECT o.*, u.full_name AS employee_name
             FROM orders o
             JOIN users u ON u.id = o.user_id
             WHERE o.customer_id = ? AND o.deleted_at IS NULL
             ORDER BY o.created_at DESC'
        );
        $stmt->execute([$customerId]);
        return $stmt->fetchAll();
    }

    public function statusHistory(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT h.from_status, h.to_status, h.changed_at,
                    COALESCE(u.full_name, "Utilisateur supprimé") AS actor_name
             FROM order_status_history h
             LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.order_id = ?
             ORDER BY h.changed_at ASC, h.id ASC'
        );
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    public function summary(
        ?int $onlyUserId,
        string $search = '',
        string $status = '',
        string $dateFrom = '',
        string $dateTo = ''
    ): array
    {
        [$where, $params] = $this->buildWhere($onlyUserId, $search, $status, $dateFrom, $dateTo);
        $today = gmdate('Y-m-d');
        $params[':today_from'] = $today . ' 00:00:00';
        $params[':today_to'] = $today . ' 23:59:59';

        $stmt = $this->db->prepare(
            "SELECT
                COUNT(*) AS orders_count,
                SUM(CASE WHEN o.status = 'en_attente' THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN o.status <> 'annulee' THEN o.total_amount ELSE 0 END) AS revenue,
                SUM(CASE WHEN o.created_at >= :today_from AND o.created_at <= :today_to THEN 1 ELSE 0 END) AS today_count
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             {$where}"
        );
        $this->bindParams($stmt, $params);
        $stmt->execute();

        $row = $stmt->fetch();
        return [
            'today_count' => (int)$row['today_count'],
            'revenue' => (float)$row['revenue'],
            'pending_count' => (int)$row['pending_count'],
            'orders_count' => (int)$row['orders_count'],
        ];
    }

    public function revenueByDay(?int $onlyUserId, string $dateFrom, string $dateTo): array
    {
        [$where, $params] = $this->buildWhere($onlyUserId, '', '', $dateFrom, $dateTo);
        $stmt = $this->db->prepare(
            "SELECT date(o.created_at) AS day,
                    SUM(CASE WHEN o.status <> 'annulee' THEN o.total_amount ELSE 0 END) AS revenue
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             {$where}
             GROUP BY date(o.created_at)
             ORDER BY day ASC"
        );
        $this->bindParams($stmt, $params);
        $stmt->execute();
        return $stmt->fetchAll();
    }

         /**
     * Produits proposables dans le formulaire de commande.
     * $keepQty : [product_id => quantité] des lignes déjà dans la commande modifiée.
     * Ces produits restent proposés, et leur stock affiché inclut la quantité déjà réservée.
     */
    public function availableProducts(array $keepQty = []): array
    {
        $ids = array_map('intval', array_keys($keepQty));
        $sql = 'SELECT id, name, size, color, price, stock, is_archived, deleted_at
                FROM products
                WHERE (is_archived = 0 AND deleted_at IS NULL AND stock > 0)';
        if ($ids !== []) {
            $sql .= ' OR id IN (' . implode(',', $ids) . ')';
        }
        $sql .= ' ORDER BY name ASC, size ASC';

        $rows = $this->db->query($sql)->fetchAll();
        foreach ($rows as $i => $row) {
            if (isset($keepQty[(int)$row['id']])) {
                $rows[$i]['stock'] = (int)$row['stock'] + (int)$keepQty[(int)$row['id']];
            }
        }
        return $rows;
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

                if (!$product || (int)$product['is_archived'] === 1 || $product['deleted_at'] !== null) {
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

            $this->recordStatusChange($orderId, null, 'en_attente', $userId);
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
    public function cancelOrderAtomic(int $orderId, ?int $actorId = null): void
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

            $this->recordStatusChange($orderId, 'en_attente', 'annulee', $actorId);
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    public function updateStatus(int $orderId, string $newStatus, ?int $actorId = null): void
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $stmt = $this->db->prepare('SELECT status FROM orders WHERE id = ? AND deleted_at IS NULL');
            $stmt->execute([$orderId]);
            $current = $stmt->fetchColumn();

            if (!$current) {
                throw new DomainException('Commande introuvable.');
            }
            if ($current === 'annulee') {
                throw new DomainException('Une commande annulée ne peut plus changer de statut.');
            }
            if ((self::NEXT_STATUS[$current] ?? null) !== $newStatus) {
                throw new DomainException('Ce changement de statut n\'est pas autorisé.');
            }

            $upd = $this->db->prepare(
                'UPDATE orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?'
            );
            $upd->execute([$newStatus, $orderId, $current]);
            if ($upd->rowCount() !== 1) {
                throw new DomainException('Cette commande vient d\'être modifiée par quelqu\'un d\'autre.');
            }

            $this->recordStatusChange($orderId, (string)$current, $newStatus, $actorId);
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    /**
     * Remplace les lignes d'une commande « En attente », recalcule le total et ajuste les stocks.
     * Tout est dans une transaction : si une étape échoue, rien n'est modifié.
     *
     * @param array<int, array{product_id: int, quantity: int}> $lines
     */
    public function updateLinesAtomic(int $orderId, array $lines, string $notes = ''): void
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
            $stmt = $this->db->prepare('SELECT id, status FROM orders WHERE id = ? AND deleted_at IS NULL');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();

            if (!$order) {
                throw new DomainException('Commande introuvable.');
            }
            if ($order['status'] !== 'en_attente') {
                throw new DomainException('Seule une commande « En attente » peut être modifiée.');
            }

            // 1. Lire les anciennes lignes
            $oldStmt = $this->db->prepare('SELECT * FROM order_items WHERE order_id = ?');
            $oldStmt->execute([$orderId]);
            $oldItems = [];
            foreach ($oldStmt->fetchAll() as $item) {
                $oldItems[(int)$item['product_id']] = $item;
            }

            // 2. Rendre au stock les quantités des anciennes lignes
            $restore = $this->db->prepare('UPDATE products SET stock = stock + ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            foreach ($oldItems as $productId => $item) {
                $restore->execute([(int)$item['quantity'], $productId]);
            }

            // 3. Supprimer les anciennes lignes
            $this->db->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$orderId]);

            // 4. Insérer les nouvelles lignes (avec contrôle du stock)
            $prodStmt = $this->db->prepare('SELECT * FROM products WHERE id = ?');
            $decStock = $this->db->prepare('UPDATE products SET stock = stock - ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND stock >= ?');
            $lineStmt = $this->db->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name_snapshot, size_snapshot, color_snapshot, unit_price, quantity, subtotal)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $total = 0.0;
            foreach ($aggregated as $productId => $qty) {
                $prodStmt->execute([$productId]);
                $product = $prodStmt->fetch();
                $old = $oldItems[$productId] ?? null;

                if (!$product) {
                    throw new DomainException('Un produit sélectionné n\'existe plus.');
                }
                // Un NOUVEAU produit doit être disponible ; un produit déjà commandé peut rester
                if ($old === null && ((int)$product['is_archived'] === 1 || $product['deleted_at'] !== null)) {
                    throw new DomainException('Un produit sélectionné n\'est plus disponible.');
                }
                if ((int)$product['stock'] < $qty) {
                    throw new DomainException("Stock insuffisant pour « {$product['name']} ({$product['size']}) » (disponible : {$product['stock']}).");
                }

                // Produit déjà dans la commande : on garde le prix et les libellés d'origine
                $unitPrice = $old !== null ? (float)$old['unit_price'] : (float)$product['price'];
                $name = $old['product_name_snapshot'] ?? $product['name'];
                $size = $old['size_snapshot'] ?? $product['size'];
                $color = $old['color_snapshot'] ?? $product['color'];
                $subtotal = round($unitPrice * $qty, 2);
                $total += $subtotal;

                $decStock->execute([$qty, $productId, $qty]);
                if ($decStock->rowCount() !== 1) {
                    throw new DomainException("Conflit de stock détecté sur l'article « {$name} ».");
                }
                $lineStmt->execute([$orderId, $productId, $name, $size, $color, $unitPrice, $qty, $subtotal]);
            }

            // 5. Recalculer le total de la commande
            $upd = $this->db->prepare(
                'UPDATE orders SET total_amount = ?, notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
            );
            $upd->execute([$total, $notes !== '' ? $notes : null, $orderId]);

            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    public function softDelete(int $orderId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE orders
             SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NULL AND status = ?'
        );
        $stmt->execute([$orderId, 'annulee']);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Seule une commande annulée peut être supprimée.');
        }
    }

    public function restore(int $orderId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE orders
             SET deleted_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NOT NULL'
        );
        $stmt->execute([$orderId]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Cette commande ne peut pas être restaurée.');
        }
    }

    public function hardDelete(int $orderId): void
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $stmt = $this->db->prepare('DELETE FROM orders WHERE id = ? AND deleted_at IS NOT NULL');
            $stmt->execute([$orderId]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('Seule une commande déjà supprimée peut être supprimée définitivement.');
            }
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    private function buildWhere(
        ?int $onlyUserId,
        string $search,
        string $status,
        string $dateFrom,
        string $dateTo
    ): array {
        $conditions = ['o.deleted_at IS NULL'];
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
        if ($dateFrom !== '') {
            $conditions[] = 'o.created_at >= :date_from';
            $params[':date_from'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== '') {
            $conditions[] = 'o.created_at <= :date_to';
            $params[':date_to'] = $dateTo . ' 23:59:59';
        }

        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

    private function recordStatusChange(
        int $orderId,
        ?string $fromStatus,
        string $toStatus,
        ?int $actorId
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO order_status_history (order_id, from_status, to_status, changed_by)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$orderId, $fromStatus, $toStatus, $actorId]);
    }

    private function bindParams(\PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
