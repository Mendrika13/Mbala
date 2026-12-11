<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\OrderController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class OrderControllerTest extends TestCase
{
    /**
     * @dataProvider dateValues
     */
    public function testCleanDateAcceptsOnlyRealIsoDates(string $input, string $expected): void
    {
        $method = new ReflectionMethod(OrderController::class, 'cleanDate');
        $method->setAccessible(true);

        $this->assertSame($expected, $method->invoke(new OrderController(), $input));
    }

    public static function dateValues(): array
    {
        return [
            'valid date' => ['2026-12-09', '2026-12-09'],
            'leap date' => ['2024-02-29', '2024-02-29'],
            'impossible day' => ['2026-02-31', ''],
            'wrong format' => ['09/12/2026', ''],
            'empty date' => ['', ''],
        ];
    }

    /**
     * @dataProvider statusHistoryRoleValues
     */
    public function testStatusHistoryIsVisibleOnlyToManagementRoles(?array $user, bool $expected): void
    {
        $method = new ReflectionMethod(OrderController::class, 'canViewStatusHistory');
        $method->setAccessible(true);

        $this->assertSame($expected, $method->invoke(new OrderController(), $user));
    }

    public static function statusHistoryRoleValues(): array
    {
        return [
            'utilisateur' => [['id' => 1, 'role' => 'utilisateur'], false],
            'gestionnaire' => [['id' => 2, 'role' => 'gestionnaire'], true],
            'administrateur' => [['id' => 3, 'role' => 'administrateur'], true],
            'non connecté' => [null, false],
        ];
    }
}
