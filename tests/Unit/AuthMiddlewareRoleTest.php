<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AuthMiddlewareRoleTest extends TestCase
{
    public function testAdministratorCanPassTheAdminRoleGuard(): void
    {
        $result = $this->runAuditRoute('administrateur');

        self::assertSame(0, $result['exit_code']);
        self::assertSame(['status' => 200, 'template' => 'admin/audit_logs.twig'], json_decode($result['stdout'], true));
    }

    /**
     * @dataProvider nonAdminRoles
     */
    public function testUserAndManagerReceive403FromTheAdminAuditRoute(string $role): void
    {
        $result = $this->runAuditRoute($role);

        self::assertSame(0, $result['exit_code']);
        self::assertSame(
            ['status' => 403, 'template' => 'errors/403.twig'],
            json_decode($result['stdout'], true)
        );
    }

    public static function nonAdminRoles(): array
    {
        return [
            'ordinary user' => ['utilisateur'],
            'manager' => ['gestionnaire'],
        ];
    }

    /**
     * @return array{exit_code:int, stdout:string, stderr:string}
     */
    private function runAuditRoute(string $role): array
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is required to exercise the middleware exit path in isolation.');
        }

        $roleLiteral = var_export($role, true);
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = new flight\Engine();
Flight::setEngine($app);
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, full_name TEXT NOT NULL, email TEXT NOT NULL)');
$db->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, user_id INTEGER NULL, action TEXT, entity_type TEXT, entity_id INTEGER NULL, details TEXT NULL, ip_address TEXT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
$app->map('db', static fn(): PDO => $db);
$app->map('renderView', static function (string $template, array $data = []): void {
    echo json_encode(['status' => http_response_code() ?: 200, 'template' => $template]);
});
$_SESSION = ['user' => ['id' => 17, 'role' => ROLE_VALUE]];
require 'app/config/routes.php';
$request = new flight\net\Request();
$request->url = '/admin/journal';
$request->method = 'GET';
$route = $app->router()->route($request);
if ($route === false || !is_callable($route->callback)) {
    echo json_encode(['error' => 'route_not_found']);
    exit(2);
}
$callback = $route->callback;
$callback();
PHP;
        $script = str_replace('ROLE_VALUE', $roleLiteral, $script);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open([PHP_BINARY, '-r', $script], $descriptors, $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return [
            'exit_code' => $exitCode,
            'stdout' => trim((string)$stdout),
            'stderr' => trim((string)$stderr),
        ];
    }
}