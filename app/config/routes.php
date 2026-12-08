<?php

declare(strict_types=1);

use App\Controller\AdminController;
use App\Controller\AuthController;
use App\Controller\CategoryController;
use App\Controller\CustomerController;
use App\Controller\DashboardController;
use App\Controller\HomeController;
use App\Controller\OrderController;
use App\Controller\ProductController;
use App\Controller\ProfileController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;

// Vérification CSRF globale sur toutes les requêtes POST
Flight::before('start', function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        CsrfMiddleware::verify();
    }
});

// Routes publiques
Flight::route('GET /', [HomeController::class, 'index']);
Flight::route('GET /inscription', [AuthController::class, 'registerForm']);
Flight::route('POST /inscription', [AuthController::class, 'register']);
Flight::route('GET /connexion', [AuthController::class, 'loginForm']);
Flight::route('POST /connexion', [AuthController::class, 'login']);
Flight::route('POST /deconnexion', [AuthController::class, 'logout']);
Flight::route('GET /mot-de-passe-oublie', [AuthController::class, 'forgotPasswordForm']);
Flight::route('POST /mot-de-passe-oublie', [AuthController::class, 'forgotPassword']);

// Profil utilisateur connecté
Flight::route('GET /profil', function () {
    AuthMiddleware::requireAuth();
    (new ProfileController())->index();
});
Flight::route('POST /profil', function () {
    AuthMiddleware::requireAuth();
    (new ProfileController())->updateProfile();
});
Flight::route('POST /profil/mot-de-passe', function () {
    AuthMiddleware::requireAuth();
    (new ProfileController())->updatePassword();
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

// Catégories (Consultation : Utilisateur et + ; Gestion : Gestionnaire et +)
Flight::route('GET /categories', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new CategoryController())->index();
});
Flight::route('POST /categories/creer', function () {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CategoryController())->store();
});
Flight::route('POST /categories/@id:[0-9]+/modifier', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new CategoryController())->update((int)$id);
});

// Produits (Consultation : Utilisateur et + ; Gestion : Gestionnaire et +)
Flight::route('GET /produits', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new ProductController())->index();
});
Flight::route('GET /produits/creer', function () {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new ProductController())->createForm();
});
Flight::route('POST /produits/creer', function () {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new ProductController())->store();
});
Flight::route('GET /produits/@id:[0-9]+', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new ProductController())->show((int)$id);
});
Flight::route('GET /produits/@id:[0-9]+/modifier', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new ProductController())->editForm((int)$id);
});
Flight::route('POST /produits/@id:[0-9]+/modifier', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new ProductController())->update((int)$id);
});
Flight::route('POST /produits/@id:[0-9]+/archiver', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new ProductController())->toggleArchive((int)$id);
});

// Commandes (Utilisateur : les siennes ; Gestionnaire et + : toutes)
Flight::route('GET /commandes', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->index();
});
Flight::route('GET /commandes/creer', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->createForm();
});
Flight::route('POST /commandes/creer', function () {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->store();
});
Flight::route('GET /commandes/@id:[0-9]+', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->show((int)$id);
});
Flight::route('POST /commandes/@id:[0-9]+/annuler', function (string $id) {
    AuthMiddleware::requireRole(['utilisateur', 'gestionnaire', 'administrateur']);
    (new OrderController())->cancel((int)$id);
});
Flight::route('POST /commandes/@id:[0-9]+/statut', function (string $id) {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new OrderController())->updateStatus((int)$id);
});

// Tableau de bord (Gestionnaire et Administrateur)
Flight::route('GET /tableau-de-bord', function () {
    AuthMiddleware::requireRole(['gestionnaire', 'administrateur']);
    (new DashboardController())->index();
});

// Administration (Administrateur uniquement)
Flight::route('GET /admin/utilisateurs', function () {
    AuthMiddleware::requireRole(['administrateur']);
    (new AdminController())->users();
});
Flight::route('POST /admin/utilisateurs/@id:[0-9]+/role', function (string $id) {
    AuthMiddleware::requireRole(['administrateur']);
    (new AdminController())->updateRole((int)$id);
});
Flight::route('POST /admin/utilisateurs/@id:[0-9]+/statut', function (string $id) {
    AuthMiddleware::requireRole(['administrateur']);
    (new AdminController())->toggleStatus((int)$id);
});
Flight::route('GET /admin/journal', function () {
    AuthMiddleware::requireRole(['administrateur']);
    (new AdminController())->auditLogs();
});
Flight::route('GET /admin/corbeille', function () {
    AuthMiddleware::requireRole(['administrateur']);
    (new AdminController())->trash();
});
Flight::route('POST /admin/corbeille/clients/@id:[0-9]+/restaurer', function (string $id) {
    AuthMiddleware::requireRole(['administrateur']);
    (new AdminController())->restoreCustomer((int)$id);
});
