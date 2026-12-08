<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Session;
use Flight;

class AuthMiddleware
{
    public static function requireAuth(): array
    {
        $user = Session::user();
        if (!$user) {
            Session::flash('error', 'Veuillez vous connecter pour accéder à cette page.');
            Flight::redirect('/connexion');
            exit;
        }
        return $user;
    }

    public static function requireRole(array $allowedRoles): array
    {
        $user = self::requireAuth();
        if (!in_array($user['role'], $allowedRoles, true)) {
            http_response_code(403);
            Flight::renderView('errors/403.twig');
            exit;
        }
        return $user;
    }
}
