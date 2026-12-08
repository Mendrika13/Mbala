<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use flight\Engine;
use flight\net\Request;
use PHPUnit\Framework\TestCase;

class RootRouteTest extends TestCase
{
    public function testRootRouteWritesHelloAndStopsRouting(): void
    {
        $app = new Engine();
        $config = new Config(['database' => ['driver' => '']]);
        $router = $app->router();

        require dirname(__DIR__, 2) . '/app/config/routes.php';

        $request = new Request();
        $request->url = '/';
        $request->method = 'GET';
        $route = $router->route($request);

        if ($route === false) {
            self::fail('The root route was not registered.');
        }

        $callback = $route->callback;
        if (!is_callable($callback)) {
            self::fail('The root route callback is not callable.');
        }

        $this->assertNull($callback());
        $this->assertSame('Hello Mbala !', $app->response()->getBody());
    }
}
