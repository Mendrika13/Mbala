<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\DashboardController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class DashboardControllerTest extends TestCase
{
    public function testChartIncludesZeroForDaysWithoutOrders(): void
    {
        $method = new ReflectionMethod(DashboardController::class, 'buildChart');
        $method->setAccessible(true);

        $chart = $method->invoke(
            new DashboardController(),
            '2026-12-01',
            '2026-12-03',
            [['day' => '2026-12-02', 'revenue' => 12500]]
        );

        self::assertCount(3, $chart['points']);
        self::assertSame(0.0, $chart['points'][0]['revenue']);
        self::assertSame(12500.0, $chart['points'][1]['revenue']);
        self::assertSame(0.0, $chart['points'][2]['revenue']);
    }
}
