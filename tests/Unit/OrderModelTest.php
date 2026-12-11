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
    }
}
