<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Session;
use PHPUnit\Framework\TestCase;

class SessionTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testFieldErrorsAreConsumedOnce(): void
    {
        Session::setFieldErrors(['notes' => 'Longueur invalide']);

        self::assertSame(['notes' => 'Longueur invalide'], Session::getFieldErrors());
        self::assertSame([], Session::getFieldErrors());
    }
}
