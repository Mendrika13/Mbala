<?php

declare(strict_types=1);

use App\Controller\AuthController;
use App\Controller\AdminController;
use App\Controller\CatalogController;
use App\Controller\CustomerController;
use App\Controller\DashboardController;
use App\Controller\ProfileController;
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
    if (Session::user()) {
        Flight::redirect('/tableau-de-bord');
        return;
    }
    Flight::renderView('welcome.twig', [
        'message' => Session::user()
            ? 'Bienvenue dans votre espace Mbala.'
            : 'Gérez votre boutique de vêtements simplement.',
        'env' => $_ENV['APP_ENV'] ?? 'production',
        'debug' => filter_var($_ENV['APP_DEBUG'] ?? 'false', FILTER_VALIDATE_BOOLEAN),
    ]);
});

Flight::route('GET /tableau-de-bord', function (): void {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new DashboardController())->index();
});
Flight::route('GET /inscription', [AuthController::class, 'registerForm']);
Flight::route('POST /inscription', [AuthController::class, 'register']);
Flight::route('GET /verifier-email', [AuthController::class, 'verifyEmail']);
Flight::route('GET /verification-email/renvoyer', [AuthController::class, 'resendVerificationForm']);
Flight::route('POST /verification-email/renvoyer', [AuthController::class, 'resendVerification']);
Flight::route('GET /connexion', [AuthController::class, 'loginForm']);
Flight::route('POST /connexion', [AuthController::class, 'login']);
Flight::route('POST /deconnexion', [AuthController::class, 'logout']);
Flight::route('GET /mot-de-passe-oublie', [AuthController::class, 'forgotPasswordForm']);
Flight::route('POST /mot-de-passe-oublie', [AuthController::class, 'forgotPassword']);
Flight::route('GET /mot-de-passe-reinitialiser', [AuthController::class, 'resetPasswordForm']);
Flight::route('POST /mot-de-passe-reinitialiser', [AuthController::class, 'resetPassword']);

Flight::route('GET /profile', [ProfileController::class, 'edit']);
Flight::route('POST /profile', [ProfileController::class, 'update']);
Flight::route('POST /profile/password', [ProfileController::class, 'changePassword']);

// Catalogue consultable sans compte ; gestion réservée aux gestionnaires et administrateurs.
Flight::route('GET /produits', [CatalogController::class, 'index']);
Flight::route('GET /produits/creer', function (): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->createProductForm();
});
Flight::route('POST /produits/creer', function (): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->storeProduct();
});
Flight::route('GET /produits/@id:[0-9]+', function (string $id): void {
    (new CatalogController())->show((int) $id);
});
Flight::route('GET /produits/@id:[0-9]+/modifier', function (string $id): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->editProductForm((int) $id);
});
Flight::route('POST /produits/@id:[0-9]+/modifier', function (string $id): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->updateProduct((int) $id);
});
Flight::route('POST /produits/@id:[0-9]+/supprimer', function (string $id): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->softDeleteProduct((int) $id);
});

Flight::route('GET /categories', [CatalogController::class, 'categories']);
Flight::route('GET /categories/creer', function (): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->createCategoryForm();
});
Flight::route('POST /categories/creer', function (): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->storeCategory();
});
Flight::route('GET /categories/@id:[0-9]+/modifier', function (string $id): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->editCategoryForm((int) $id);
});
Flight::route('POST /categories/@id:[0-9]+/modifier', function (string $id): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->updateCategory((int) $id);
});
Flight::route('POST /categories/@id:[0-9]+/supprimer', function (string $id): void {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CatalogController())->softDeleteCategory((int) $id);
});

// Corbeille et suppression définitive réservées au rôle administrateur.
Flight::route('GET /admin/catalogue/corbeille', function (): void {
    AuthMiddleware::requireRole(['administrateur']);
    (new CatalogController())->trash();
});
Flight::route('POST /admin/catalogue/produits/@id:[0-9]+/restaurer', function (string $id): void {
    AuthMiddleware::requireRole(['administrateur']);
    (new CatalogController())->restoreProduct((int) $id);
});
Flight::route('POST /admin/catalogue/produits/@id:[0-9]+/supprimer-definitivement', function (string $id): void {
    AuthMiddleware::requireRole(['administrateur']);
    (new CatalogController())->hardDeleteProduct((int) $id);
});
Flight::route('POST /admin/catalogue/categories/@id:[0-9]+/restaurer', function (string $id): void {
    AuthMiddleware::requireRole(['administrateur']);
    (new CatalogController())->restoreCategory((int) $id);
});
Flight::route('POST /admin/catalogue/categories/@id:[0-9]+/supprimer-definitivement', function (string $id): void {
    AuthMiddleware::requireRole(['administrateur']);
    (new CatalogController())->hardDeleteCategory((int) $id);
});
Flight::route('GET /admin/journal', function (): void {
    AuthMiddleware::requireRole(['administrateur']);
    (new AdminController())->auditLogs();
});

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
Flight::route('GET /commandes/corbeille', function () {
    AuthMiddleware::requireRole(['administrateur']);
    (new OrderController())->trash();
});
Flight::route('POST /commandes/@id:[0-9]+/restaurer', function (string $id) {
    AuthMiddleware::requireRole(['administrateur']);
    (new OrderController())->restore((int)$id);
});
Flight::route('POST /commandes/@id:[0-9]+/supprimer-definitivement', function (string $id) {
    AuthMiddleware::requireRole(['administrateur']);
    (new OrderController())->hardDelete((int)$id);
});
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
Flight::route('POST /commandes/@id:[0-9]+/supprimer', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new OrderController())->softDelete((int)$id);
});
