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
        (new AuditLog())->log((int)$currentAdmin['id'], 'CHANGE_ROLE', 'users', $id, "Rôle du compte #{$id} modifié : {$role}.");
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
        (new AuditLog())->log((int)$currentAdmin['id'], 'TOGGLE_USER_STATUS', 'users', $id, "Compte #{$id} {$actionLabel}.");
        Session::flash('success', "Compte {$actionLabel}.");
        Flight::redirect('/admin/utilisateurs');
    }

    public function auditLogs(): void
    {
        $pageInput = $_GET['page'] ?? '1';
        $pageValue = is_string($pageInput) || is_int($pageInput)
            ? filter_var($pageInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $page = $pageValue === false ? 1 : $pageValue;
        $model = new AuditLog();
        $actionInput = $_GET['action'] ?? '';
        $userInput = $_GET['user_id'] ?? '';
        $dateFromInput = $_GET['date_from'] ?? '';
        $dateToInput = $_GET['date_to'] ?? '';
        $filters = [
            'action' => is_string($actionInput) ? Validator::cleanString($actionInput, 80) : '',
            'user_id' => is_string($userInput) ? Validator::cleanString($userInput, 20) : '',
            'date_from' => $this->cleanDate(is_string($dateFromInput) ? $dateFromInput : ''),
            'date_to' => $this->cleanDate(is_string($dateToInput) ? $dateToInput : ''),
        ];
        if ($filters['user_id'] !== 'unknown' && filter_var($filters['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            $filters['user_id'] = '';
        }
        if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to']) {
            [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
        }

        $pagination = $model->paginate($page, 20, $filters);
        $baseQuery = http_build_query(array_filter($filters, static fn($value): bool => $value !== ''));
        Flight::renderView('admin/audit_logs.twig', [
            'pagination' => $pagination,
            'filters' => $filters,
            'actions' => $model->availableActions(),
            'users' => $model->availableUsers(),
            'has_filters' => $baseQuery !== '',
            'base_query' => $baseQuery,
        ]);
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

    private function cleanDate(string $value): string
    {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
            return '';
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));
        return checkdate($month, $day, $year) ? $value : '';
    }
}
