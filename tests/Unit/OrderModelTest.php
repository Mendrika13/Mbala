<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Order;
use DomainException;
use PDO;
use PHPUnit\Framework\TestCase;

class OrderModelTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('PRAGMA foreign_keys = ON');
        $schema = file_get_contents(dirname(__DIR__, 2) . '/migrations/001_schema.sql');
        self::assertNotFalse($schema);
        $this->db->exec($schema);

        $this->db->exec("INSERT INTO users (full_name, email, password_hash, role) VALUES
            ('Utilisateur 1', 'un@mbala.mg', 'hash', 'utilisateur'),
            ('Utilisateur 2', 'deux@mbala.mg', 'hash', 'utilisateur')");
        $this->db->exec("INSERT INTO customers (full_name, phone) VALUES ('Client', '0340000000')");
        $this->db->exec("INSERT INTO categories (name) VALUES ('Vêtements')");
        $this->db->exec("INSERT INTO products (category_id, sku, name, size, color, price, stock)
            VALUES (1, 'SKU-1', 'Chemise', 'M', 'Bleu', 10000, 10)");
    }

    public function testSummaryUsesUserScopeAndActiveOrders(): void
    {
        $model = new Order($this->db);
        $firstId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 1]]);
        $secondId = $model->createOrderAtomic(1, 2, [['product_id' => 1, 'quantity' => 2]]);

        self::assertSame(1, $model->summary(1)['orders_count']);
        self::assertSame(2, $model->summary(null)['orders_count']);

        $model->cancelOrderAtomic($firstId);
        $model->softDelete($firstId);
        self::assertSame(0, $model->summary(1)['orders_count']);
        self::assertSame(1, $model->summary(null)['orders_count']);
        self::assertNotNull($model->findDeletedById($firstId));
        self::assertNotNull($model->findById($secondId));
    }

    public function testStatusHistoryRecordsInitialProgressionAndCancellation(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 1]]);

        $history = $this->db->query(
            'SELECT from_status, to_status, changed_by
             FROM order_status_history
             WHERE order_id = ' . $orderId . '
             ORDER BY id ASC'
        )->fetchAll();

        self::assertSame([
            ['from_status' => null, 'to_status' => 'en_attente', 'changed_by' => 1],
        ], $history);

        $model->updateStatus($orderId, 'confirmee', 2);
        $model->updateStatus($orderId, 'preparee', 2);
        $model->updateStatus($orderId, 'livree', 2);

        $cancelledOrderId = $model->createOrderAtomic(
            1,
            1,
            [['product_id' => 1, 'quantity' => 1]]
        );
        $model->cancelOrderAtomic($cancelledOrderId, 2);

        $history = $this->db->query(
            'SELECT from_status, to_status, changed_by
             FROM order_status_history
             WHERE order_id = ' . $orderId . '
             ORDER BY id ASC'
        )->fetchAll();

        self::assertSame([
            ['from_status' => null, 'to_status' => 'en_attente', 'changed_by' => 1],
            ['from_status' => 'en_attente', 'to_status' => 'confirmee', 'changed_by' => 2],
            ['from_status' => 'confirmee', 'to_status' => 'preparee', 'changed_by' => 2],
            ['from_status' => 'preparee', 'to_status' => 'livree', 'changed_by' => 2],
        ], $history);

        $cancelHistory = $this->db->query(
            'SELECT from_status, to_status, changed_by
             FROM order_status_history
             WHERE order_id = ' . $cancelledOrderId . '
             ORDER BY id ASC'
        )->fetchAll();
        self::assertSame([
            ['from_status' => null, 'to_status' => 'en_attente', 'changed_by' => 1],
            ['from_status' => 'en_attente', 'to_status' => 'annulee', 'changed_by' => 2],
        ], $cancelHistory);
    }

    public function testEachAuthorizedTransitionCreatesOneHistoryEntry(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 1]]);

        $model->updateStatus($orderId, 'confirmee', 2);
        $model->updateStatus($orderId, 'preparee', 2);
        $model->updateStatus($orderId, 'livree', 2);

        $transitions = $this->db->query(
            'SELECT COUNT(*) FROM order_status_history WHERE order_id = ' . $orderId
        )->fetchColumn();

        self::assertSame(4, (int)$transitions);
        self::assertSame(
            4,
            (int)$this->db->query(
                'SELECT COUNT(DISTINCT to_status)
                 FROM order_status_history WHERE order_id = ' . $orderId
            )->fetchColumn()
        );

        try {
            $this->db->prepare(
                'INSERT INTO order_status_history (order_id, from_status, to_status, changed_by)
                 VALUES (?, ?, ?, ?)'
            )->execute([$orderId, 'en_attente', 'confirmee', 2]);
            self::fail('Une transition déjà enregistrée doit être refusée.');
        } catch (\PDOException $exception) {
            self::assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
        }
    }

    public function testStatusChangeIsRolledBackWhenHistoryInsertionFails(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 1]]);
        $this->db->exec(
            "CREATE TRIGGER reject_history BEFORE INSERT ON order_status_history
             BEGIN
                 SELECT RAISE(ABORT, 'history unavailable');
             END"
        );

        try {
            $model->updateStatus($orderId, 'confirmee', 2);
            self::fail('La transaction doit échouer lorsque l’historique ne peut pas être enregistré.');
        } catch (\PDOException $exception) {
            self::assertStringContainsString('history unavailable', $exception->getMessage());
        }

        self::assertSame(
            'en_attente',
            $this->db->query('SELECT status FROM orders WHERE id = ' . $orderId)->fetchColumn()
        );
        self::assertSame(
            1,
            (int)$this->db->query(
                'SELECT COUNT(*) FROM order_status_history WHERE order_id = ' . $orderId
            )->fetchColumn()
        );
    }

    public function testCancellationRollsBackStockAndHistoryWhenHistoryInsertionFails(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 3]]);
        $stockBefore = (int)$this->db->query(
            'SELECT stock FROM products WHERE id = 1'
        )->fetchColumn();
        $this->db->exec(
            "CREATE TRIGGER reject_cancel_history BEFORE INSERT ON order_status_history
             WHEN NEW.to_status = 'annulee'
             BEGIN
                 SELECT RAISE(ABORT, 'cancel history unavailable');
             END"
        );

        try {
            $model->cancelOrderAtomic($orderId, 2);
            self::fail('L’annulation doit échouer si son historique ne peut pas être enregistré.');
        } catch (\PDOException $exception) {
            self::assertStringContainsString('cancel history unavailable', $exception->getMessage());
        }

        self::assertSame(
            'en_attente',
            $this->db->query('SELECT status FROM orders WHERE id = ' . $orderId)->fetchColumn()
        );
        self::assertSame(
            $stockBefore,
            (int)$this->db->query('SELECT stock FROM products WHERE id = 1')->fetchColumn()
        );
        self::assertSame(
            1,
            (int)$this->db->query(
                'SELECT COUNT(*) FROM order_status_history WHERE order_id = ' . $orderId
            )->fetchColumn()
        );
    }

    public function testCancellationRestoresStockAndRecordsHistory(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 3]]);
        $stockAfterCreation = (int)$this->db->query(
            'SELECT stock FROM products WHERE id = 1'
        )->fetchColumn();

        $model->cancelOrderAtomic($orderId, 2);

        self::assertSame(
            10,
            (int)$this->db->query('SELECT stock FROM products WHERE id = 1')->fetchColumn()
        );
        self::assertSame(7, $stockAfterCreation);
        self::assertSame(
            'annulee',
            $this->db->query('SELECT status FROM orders WHERE id = ' . $orderId)->fetchColumn()
        );
        self::assertSame(
            [['from_status' => 'en_attente', 'to_status' => 'annulee', 'changed_by' => 2]],
            $this->db->query(
                'SELECT from_status, to_status, changed_by
                 FROM order_status_history
                 WHERE order_id = ' . $orderId . ' AND to_status = "annulee"'
            )->fetchAll()
        );
    }

    public function testStatusHistoryIsChronologicalAndIncludesActorName(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 1]]);
        $model->updateStatus($orderId, 'confirmee', 2);

        $history = $model->statusHistory($orderId);

        self::assertCount(2, $history);
        self::assertNull($history[0]['from_status']);
        self::assertSame('en_attente', $history[0]['to_status']);
        self::assertSame('Utilisateur 1', $history[0]['actor_name']);
        self::assertSame('en_attente', $history[1]['from_status']);
        self::assertSame('confirmee', $history[1]['to_status']);
        self::assertSame('Utilisateur 2', $history[1]['actor_name']);
    }

    public function testForbiddenStatusTransitionIsRejectedWithoutHistory(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 1]]);

        try {
            $model->updateStatus($orderId, 'livree', 2);
            self::fail('Une transition interdite doit être refusée.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('n\'est pas autorisé', $exception->getMessage());
        }

        self::assertSame(
            'en_attente',
            $this->db->query('SELECT status FROM orders WHERE id = ' . $orderId)->fetchColumn()
        );
        self::assertSame(
            1,
            (int)$this->db->query(
                'SELECT COUNT(*) FROM order_status_history WHERE order_id = ' . $orderId
            )->fetchColumn()
        );
    }

    public function testSoftDeleteRequiresCancellationAndHardDeleteCascadesItems(): void
    {
        $model = new Order($this->db);
        $orderId = $model->createOrderAtomic(1, 1, [['product_id' => 1, 'quantity' => 1]]);

        try {
            $model->softDelete($orderId);
            self::fail('Une commande non annulée ne doit pas être supprimée.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('annulée', $exception->getMessage());
        }

        $model->cancelOrderAtomic($orderId);
        $model->softDelete($orderId);
        $model->hardDelete($orderId);

        self::assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM orders WHERE id = ' . $orderId)->fetchColumn());
        self::assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM order_items WHERE order_id = ' . $orderId)->fetchColumn());
        self::assertSame(
            0,
            (int)$this->db->query(
                'SELECT COUNT(*) FROM order_status_history WHERE order_id = ' . $orderId
            )->fetchColumn()
        );
    }
}
