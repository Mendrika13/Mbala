<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Csrf;
use App\Utils\Session;
use Flight;

class CsrfMiddleware
{
    public static function verify(): void
    {
        $submitted = $_POST['_csrf'] ?? null;
        if (!Csrf::validate($submitted)) {
            http_response_code(419);
            Session::flash('error', 'Jeton de sécurité invalide ou formulaire déjà soumis. Veuillez réessayer.');
            $referer = $_SERVER['HTTP_REFERER'] ?? '/';
            Flight::redirect($referer);
            exit;
        }
        // Rotation après validation pour empêcher le double envoi (RG-12)
        Csrf::rotate();
    }
}
