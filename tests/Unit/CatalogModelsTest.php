<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Category;
use App\Model\Order;
use App\Model\Product;
use DomainException;
use PDO;
use PHPUnit\Framework\TestCase;

class CatalogModelsTest extends TestCase
{
    private PDO $db;
    private Category $categories;
    private Product $products;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('PRAGMA foreign_keys = ON');

        $root = dirname(__DIR__, 2);
        $schema = file_get_contents($root . '/migrations/001_schema.sql');
        $categoryMigration = file_get_contents($root . '/migrations/002_category_updated_at.sql');
        self::assertNotFalse($schema);
        self::assertNotFalse($categoryMigration);
        $this->db->exec($schema);
        $this->db->exec($categoryMigration);

        $this->categories = new Category($this->db);
        $this->products = new Product($this->db);
    }

    public function testCategoriesCanBeCreatedListedAndUpdated(): void
    {
        $this->categories->create('Vestes', 'Vestes et manteaux');
        $categoryId = $this->categories->create('Accessoires', null);

        $categories = $this->categories->allActive();
        $this->assertSame(['Accessoires', 'Vestes'], array_column($categories, 'name'));
        $this->assertNotEmpty($categories[0]['updated_at']);
        $this->assertSame('Accessoires', $this->categories->findActiveById($categoryId)['name']);
        $this->assertTrue($this->categories->nameExists('Vestes'));
        $this->assertFalse($this->categories->nameExists('Accessoires', $categoryId));

        $this->categories->update($categoryId, 'Accessoires mode', 'Accessoires');
        $updated = $this->categories->findActiveById($categoryId);
        $this->assertSame('Accessoires mode', $updated['name']);
        $this->assertSame('Accessoires', $updated['description']);
    }

    public function testProductsCanBeCreatedJoinedUpdatedAndFiltered(): void
    {
        $categoryId = $this->categories->create('Hauts', null);
        $productId = $this->products->create([
            'category_id' => $categoryId,
            'sku' => 'MBL-TSH-001',
            'name' => 'T-shirt Mbala',
            'description' => 'Coton',
            'size' => 'M',
            'color' => 'Noir',
            'price' => 35000.0,
            'stock' => 12,
        ]);

        $product = $this->products->findActiveById($productId);
        $this->assertSame('Hauts', $product['category_name']);
        $this->assertSame('MBL-TSH-001', $product['sku']);
        $this->assertTrue($this->products->skuExists('MBL-TSH-001'));
        $this->assertFalse($this->products->skuExists('MBL-TSH-001', $productId));

        $this->products->update($productId, [
            'category_id' => $categoryId,
            'sku' => 'MBL-TSH-002',
            'name' => 'T-shirt Mbala bio',
            'description' => null,
            'size' => 'L',
            'color' => 'Blanc',
            'price' => 42000.0,
            'stock' => 8,
        ]);

        $updated = $this->products->findActiveById($productId);
        $this->assertSame('T-shirt Mbala bio', $updated['name']);
        $this->assertSame('MBL-TSH-002', $updated['sku']);
        $this->assertSame('L', $updated['size']);
        $this->assertEquals(42000.0, (float) $updated['price']);
        $this->assertCount(1, $this->products->allActive());

        $this->db->exec(
            "UPDATE products SET is_archived = 1 WHERE id = " . (int) $productId
        );
        $this->assertNull($this->products->findActiveById($productId));
        $this->assertSame([], $this->products->allActive());
    }

    public function testProductForeignKeyAndCheckConstraintsAreEnforced(): void
    {
        $this->expectException(\PDOException::class);
        $this->products->create([
            'category_id' => 999,
            'sku' => 'MBL-TSH-999',
            'name' => 'Produit sans catégorie',
            'description' => null,
            'size' => 'M',
            'color' => 'Noir',
            'price' => 1000.0,
            'stock' => 1,
        ]);
    }

    public function testProductsCanBeSearchedFilteredAndSortedTogether(): void
    {
        $topsId = $this->categories->create('Hauts', null);
        $pantsId = $this->categories->create('Pantalons', null);
        $firstId = $this->products->create([
            'category_id' => $topsId,
            'sku' => 'MBL-TSH-101',
            'name' => 'T-shirt bleu',
            'description' => 'Coton doux',
            'size' => 'M',
            'color' => 'Bleu',
            'price' => 35000.0,
            'stock' => 12,
        ]);
        $secondId = $this->products->create([
            'category_id' => $topsId,
            'sku' => 'MBL-TSH-102',
            'name' => 'T-shirt noir',
            'description' => 'Coton doux',
            'size' => 'L',
            'color' => 'Noir',
            'price' => 25000.0,
            'stock' => 8,
        ]);
        $this->products->create([
            'category_id' => $pantsId,
            'sku' => 'MBL-PNT-103',
            'name' => 'Pantalon bleu',
            'description' => null,
            'size' => '40',
            'color' => 'Bleu',
            'price' => 45000.0,
            'stock' => 3,
        ]);

        $filtered = $this->products->allActive('bleu', $topsId, 'price', 'desc');
        $this->assertCount(1, $filtered);
        $this->assertSame($firstId, (int) $filtered[0]['id']);

        $byPrice = $this->products->allActive('', null, 'price', 'asc');
        $this->assertSame([$secondId, $firstId], array_map(
            'intval',
            array_column(array_slice($byPrice, 0, 2), 'id')
        ));

        $fallback = $this->products->allActive('', null, 'name; DROP TABLE products', 'desc;');
        $this->assertSame(
            ['Pantalon bleu', 'T-shirt bleu', 'T-shirt noir'],
            array_column($fallback, 'name')
        );

        $this->assertSame([], $this->products->allActive('introuvable'));
        $this->assertSame([], $this->products->allActive('bleu', 999));
        $this->assertSame([], $this->products->allActive('%'));
    }

    public function testProductCanBeSoftDeletedRestoredAndHardDeletePreservesOrderHistory(): void
    {
        $categoryId = $this->categories->create('Chaussures', null);
        $productId = $this->products->create([
            'category_id' => $categoryId,
            'sku' => 'MBL-CHS-001',
            'name' => 'Baskets Mbala',
            'description' => null,
            'size' => '40',
            'color' => 'Blanc',
            'price' => 65000.0,
            'stock' => 5,
        ]);

        $this->products->softDelete($productId);
        $this->assertNull($this->products->findActiveById($productId));
        $this->assertCount(1, $this->products->allTrashed());

        $this->products->restore($productId);
        $this->assertNotNull($this->products->findActiveById($productId));
        $this->products->softDelete($productId);

        $this->db->exec(
            "INSERT INTO users (full_name, email, password_hash) VALUES ('Test', 'test@example.test', 'hash')"
        );
        $this->db->exec(
            "INSERT INTO customers (full_name, phone) VALUES ('Client test', '0000000')"
        );
        $this->db->exec(
            "INSERT INTO orders (reference, customer_id, user_id) VALUES ('TEST-ORDER', 1, 1)"
        );
        $item = $this->db->prepare(
            'INSERT INTO order_items
                (order_id, product_id, product_name_snapshot, size_snapshot, color_snapshot, unit_price, quantity, subtotal)
             VALUES (1, ?, ?, ?, ?, ?, 1, ?)'
        );
        $item->execute([$productId, 'Baskets Mbala', '40', 'Blanc', 65000, 65000]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('lié à des commandes');
        $this->products->hardDelete($productId);
    }

    public function testProductWithoutOrderHistoryCanBePermanentlyDeletedFromTrash(): void
    {
        $categoryId = $this->categories->create('Accessoires', null);
        $productId = $this->products->create([
            'category_id' => $categoryId,
            'sku' => 'MBL-ACC-001',
            'name' => 'Ceinture Mbala',
            'description' => null,
            'size' => 'Unique',
            'color' => 'Noir',
            'price' => 20000.0,
            'stock' => 2,
        ]);
        $this->products->softDelete($productId);

        $this->products->hardDelete($productId);

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $this->assertSame(0, (int) $stmt->fetchColumn());
    }

    public function testCategoryDeletionIsBlockedWhileProductsReferenceIt(): void
    {
        $categoryId = $this->categories->create('Manteaux', null);
        $productId = $this->products->create([
            'category_id' => $categoryId,
            'sku' => 'MBL-MAN-001',
            'name' => 'Manteau Mbala',
            'description' => null,
            'size' => 'M',
            'color' => 'Gris',
            'price' => 90000.0,
            'stock' => 1,
        ]);
        $this->products->softDelete($productId);

        try {
            $this->categories->softDelete($categoryId);
            $this->fail('A category referenced by a product must not be deleted.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('produits liés', $e->getMessage());
        }

        $this->products->hardDelete($productId);
        $this->categories->softDelete($categoryId);
        $this->assertNull($this->categories->findActiveById($categoryId));
        $this->assertCount(1, $this->categories->allTrashed());

        try {
            $this->categories->hardDelete($categoryId);
            $this->assertCount(0, $this->categories->allTrashed());
        } catch (DomainException $e) {
            $this->fail($e->getMessage());
        }
    }

    public function testSoftDeletedProductCannotBeAddedToANewOrder(): void
    {
        $categoryId = $this->categories->create('Chemises', null);
        $productId = $this->products->create([
            'category_id' => $categoryId,
            'sku' => 'MBL-CHM-001',
            'name' => 'Chemise Mbala',
            'description' => null,
            'size' => 'L',
            'color' => 'Bleu',
            'price' => 50000.0,
            'stock' => 3,
        ]);
        $this->db->exec(
            "INSERT INTO users (full_name, email, password_hash) VALUES ('Test', 'order@example.test', 'hash')"
        );
        $this->db->exec(
            "INSERT INTO customers (full_name, phone) VALUES ('Client test', '0000000')"
        );
        $this->products->softDelete($productId);

        try {
            (new Order($this->db))->createOrderAtomic(1, 1, [
                ['product_id' => $productId, 'quantity' => 1],
            ]);
            $this->fail('A soft-deleted product must not be added to a new order.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('plus disponible', $e->getMessage());
        }
    }
}
