<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AuditLog;
use App\Model\Customer;
use App\Model\User;
use App\Utils\Session;
use App\Utils\Validator;
use Flight;

class AdminController
{
    public function users(): void
    {
        $users = (new User())->all();
        Flight::renderView('admin/users.twig', ['users' => $users]);
    }

    public function updateRole(int $id): void
    {
        $currentAdmin = Session::user();
        if ((int)$currentAdmin['id'] === $id) {
            Session::flash('error', 'Vous ne pouvez pas modifier votre propre rôle.');
            Flight::redirect('/admin/utilisateurs');
            return;
        }

        $role = Validator::cleanString($_POST['role'] ?? '', 30);
        if (!in_array($role, ['utilisateur', 'gestionnaire', 'administrateur'], true)) {
            Session::flash('error', 'Rôle invalide.');
            Flight::redirect('/admin/utilisateurs');
            return;
        }

        $userModel = new User();
        $target = $userModel->findById($id);
        if (!$target) {
            Flight::notFound();
            return;
        }

        $userModel->updateRole($id, $role);
        (new AuditLog())->log((int)$currentAdmin['id'], 'CHANGE_ROLE', 'users', $id, "Rôle de {$target['email']} -> {$role}");
        Session::flash('success', "Rôle de {$target['full_name']} mis à jour.");
        Flight::redirect('/admin/utilisateurs');
    }

    public function toggleStatus(int $id): void
    {
        $currentAdmin = Session::user();
        if ((int)$currentAdmin['id'] === $id) {
            Session::flash('error', 'Vous ne pouvez pas désactiver votre propre compte.');
            Flight::redirect('/admin/utilisateurs');
            return;
        }

        $userModel = new User();
        $target = $userModel->findById($id);
        if (!$target) {
            Flight::notFound();
            return;
        }

        $newState = (int)$target['is_active'] === 1 ? 0 : 1;
        $userModel->setActive($id, $newState);

        $actionLabel = $newState === 1 ? 'activé' : 'désactivé';
        (new AuditLog())->log((int)$currentAdmin['id'], 'TOGGLE_USER_STATUS', 'users', $id, "Compte {$target['email']} {$actionLabel}");
        Session::flash('success', "Compte {$actionLabel}.");
        Flight::redirect('/admin/utilisateurs');
    }

    public function auditLogs(): void
    {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $pagination = (new AuditLog())->paginate($page, 20);
        Flight::renderView('admin/audit_logs.twig', ['pagination' => $pagination]);
    }

    public function trash(): void
    {
        $deletedCustomers = (new Customer())->allDeleted();
        Flight::renderView('admin/trash.twig', ['deleted_customers' => $deletedCustomers]);
    }

    public function restoreCustomer(int $id): void
    {
        (new Customer())->restore($id);
        (new AuditLog())->log((int)Session::user()['id'], 'RESTORE', 'customers', $id, "Restauration client #{$id}");
        Session::flash('success', 'Client restauré dans la liste active.');
        Flight::redirect('/admin/corbeille');
    }
}
