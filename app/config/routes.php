<?php

declare(strict_types=1);

use App\Controller\AuthController;
use App\Controller\CustomerController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Utils\Session;
use App\Controller\OrderController;

// Verify CSRF tokens for all POST requests.
Flight::before('start', function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        CsrfMiddleware::verify();
    }
});

// Routes publiques
Flight::route('GET /', function (): void {
    Flight::renderView('welcome.twig', [
        'message' => Session::user()
            ? 'Bienvenue dans votre espace Mbala.'
            : 'Gérez votre boutique de vêtements simplement.',
        'env' => $_ENV['APP_ENV'] ?? 'production',
        'debug' => filter_var($_ENV['APP_DEBUG'] ?? 'false', FILTER_VALIDATE_BOOLEAN),
    ]);
});
Flight::route('GET /inscription', [AuthController::class, 'registerForm']);
Flight::route('POST /inscription', [AuthController::class, 'register']);
Flight::route('GET /connexion', [AuthController::class, 'loginForm']);
Flight::route('POST /connexion', [AuthController::class, 'login']);
Flight::route('POST /deconnexion', [AuthController::class, 'logout']);
Flight::route('GET /mot-de-passe-oublie', [AuthController::class, 'forgotPasswordForm']);
Flight::route('POST /mot-de-passe-oublie', [AuthController::class, 'forgotPassword']);

// Clients (Utilisateur et + ; suppression : Gestionnaire et +)
Flight::route('GET /clients', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new CustomerController())->index();
});
Flight::route('GET /clients/creer', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new CustomerController())->createForm();
});
Flight::route('POST /clients/creer', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new CustomerController())->store();
});
Flight::route('GET /clients/@id:[0-9]+', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new CustomerController())->show((int)$id);
});
Flight::route('GET /clients/@id:[0-9]+/modifier', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new CustomerController())->editForm((int)$id);
});
Flight::route('POST /clients/@id:[0-9]+/modifier', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new CustomerController())->update((int)$id);
});
Flight::route('POST /clients/@id:[0-9]+/supprimer', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CustomerController())->delete((int)$id);
});
// Commandes (Utilisateur et + ; un utilisateur ne voit que les siennes)
Flight::route('GET /commandes', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->index();
});
Flight::route('GET /commandes/@id:[0-9]+', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->show((int)$id);
});

Flight::route('GET /commandes/creer', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->createForm();
});
Flight::route('POST /commandes/creer', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->store();
});
Flight::route('GET /commandes/@id:[0-9]+/modifier', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->editForm((int)$id);
});
Flight::route('POST /commandes/@id:[0-9]+/modifier', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->update((int)$id);
});
// Statut et annulation : Gestionnaire et Administrateur seulement
Flight::route('POST /commandes/@id:[0-9]+/statut', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new OrderController())->changeStatus((int)$id);
});
Flight::route('POST /commandes/@id:[0-9]+/annuler', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new OrderController())->cancel((int)$id);
});
