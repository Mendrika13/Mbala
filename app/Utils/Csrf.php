<?php

declare(strict_types=1);

namespace App\Utils;

class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function field(): string
    {
        $token = htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="_csrf" value="' . $token . '">';
    }

    public static function validate(?string $submittedToken): bool
    {
        $sessionToken = $_SESSION['_csrf_token'] ?? '';
        if ($sessionToken === '' || !$submittedToken) {
            return false;
        }
        return hash_equals($sessionToken, $submittedToken);
    }

    public static function rotate(): void
    {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
}
