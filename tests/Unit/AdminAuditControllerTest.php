<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminController;
use flight\Engine;
use Flight;
use PDO;
use PHPUnit\Framework\TestCase;

class AdminAuditControllerTest extends TestCase
{
    private PDO $db;
    private ?array $originalGet;
    private ?array $rendered;

    protected function setUp(): void
    {
        $this->originalGet = $_GET ?? null;
        $this->rendered = null;
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, full_name TEXT NOT NULL, email TEXT NOT NULL)');
        $this->db->exec(
            'CREATE TABLE audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                action TEXT NOT NULL,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NULL,
                details TEXT NULL,
                ip_address TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec("INSERT INTO users (id, full_name, email) VALUES (1, 'Admin', 'admin@example.test')");
        $this->db->exec("INSERT INTO audit_logs (user_id, action, entity_type) VALUES (1, 'LOGIN', 'users')");

        $app = new Engine();
        $app->map('db', fn(): PDO => $this->db);
        $app->map('renderView', function (string $template, array $data = []): void {
            $this->rendered = ['template' => $template, 'data' => $data];
        });
        Flight::setEngine($app);
    }

    protected function tearDown(): void
    {
        if ($this->originalGet === null) {
            unset($_GET);
        } else {
            $_GET = $this->originalGet;
        }
    }

    public function testMalformedArrayFiltersAreIgnoredInsteadOfCausingTypeErrors(): void
    {
        $_GET = [
            'page' => ['2'],
            'action' => ['LOGIN'],
            'user_id' => ['1'],
            'date_from' => ['2026-12-11'],
            'date_to' => '2026-02-31',
        ];

        (new AdminController())->auditLogs();

        self::assertSame('admin/audit_logs.twig', $this->rendered['template']);
        self::assertSame(1, $this->rendered['data']['pagination']['page']);
        self::assertSame(1, $this->rendered['data']['pagination']['total']);
        self::assertSame(['action' => '', 'user_id' => '', 'date_from' => '', 'date_to' => ''], $this->rendered['data']['filters']);
    }

    public function testValidFiltersArePassedToThePaginatedAuditQuery(): void
    {
        $_GET = [
            'action' => 'LOGIN',
            'user_id' => '1',
            'date_from' => '2026-12-11',
            'date_to' => '2026-12-11',
            'page' => '1',
        ];
        $this->db->exec("UPDATE audit_logs SET created_at = '2026-12-11 12:00:00'");

        (new AdminController())->auditLogs();

        self::assertSame(1, $this->rendered['data']['pagination']['total']);
        self::assertSame('LOGIN', $this->rendered['data']['filters']['action']);
        self::assertSame('1', $this->rendered['data']['filters']['user_id']);
        self::assertTrue($this->rendered['data']['has_filters']);
    }
}