<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AuditLog;
use App\Model\Customer;
use App\Model\Order;
use App\Utils\Session;
use App\Utils\Validator;
use Flight;

class CustomerController
{
    public function index(): void
    {
        $search = Validator::cleanString($_GET['q'] ?? '', 100);
        $sort = Validator::cleanString($_GET['sort'] ?? 'created_at', 30);
        $dir = Validator::cleanString($_GET['dir'] ?? 'DESC', 4);
        $page = max(1, (int)($_GET['page'] ?? 1));

        $result = (new Customer())->paginate($search, $sort, $dir, $page, 10);

        Flight::renderView('customers/index.twig', [
            'pagination' => $result,
            'filters' => [
                'q' => $search,
                'sort' => $sort,
                'dir' => strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC',
            ],
        ]);
    }

    public function show(int $id): void
    {
        $customer = (new Customer())->findActiveById($id);
        if (!$customer) {
            Flight::notFound();
            return;
        }

        $orders = (new Order())->findByCustomerId($id);

        Flight::renderView('customers/show.twig', [
            'customer' => $customer,
            'orders' => $orders,
            'statuses' => Order::STATUSES,
        ]);
    }

    public function createForm(): void
    {
        Flight::renderView('customers/form.twig', [
            'customer' => Session::getOldInput(),
            'is_edit' => false,
            'field_errors' => Session::getFieldErrors(),
        ]);
    }

    public function store(): void
    {
        $data = $this->readCustomerData();
        Session::setOldInput($data);

        $fieldErrors = $this->validateCustomerData($data);
        if ($fieldErrors !== []) {
            Session::setFieldErrors($fieldErrors);
            Session::flash('error', 'Veuillez corriger les champs indiqués.');
            Flight::redirect('/clients/creer');
            return;
        }

        $id = (new Customer())->create($data);
        Session::getOldInput();
        Session::getFieldErrors();
        (new AuditLog())->log(Session::user()['id'], 'CREATE', 'customers', $id, "Création du client {$data['full_name']}");
        Session::flash('success', 'Client créé avec succès.');
        Flight::redirect("/clients/{$id}");
    }

    public function editForm(int $id): void
    {
        $customer = (new Customer())->findActiveById($id);
        if (!$customer) {
            Flight::notFound();
            return;
        }

        $old = Session::getOldInput();
        Flight::renderView('customers/form.twig', [
            'customer' => $old ?: $customer,
            'is_edit' => true,
            'field_errors' => Session::getFieldErrors(),
        ]);
    }

    public function update(int $id): void
    {
        $model = new Customer();
        $customer = $model->findActiveById($id);
        if (!$customer) {
            Flight::notFound();
            return;
        }

        $data = $this->readCustomerData();
        Session::setOldInput($data);

        $fieldErrors = $this->validateCustomerData($data);
        if ($fieldErrors !== []) {
            Session::setFieldErrors($fieldErrors);
            Session::flash('error', 'Veuillez corriger les champs indiqués.');
            Flight::redirect("/clients/{$id}/modifier");
            return;
        }

        $model->update($id, $data);
        Session::getOldInput();
        Session::getFieldErrors();
        (new AuditLog())->log(Session::user()['id'], 'UPDATE', 'customers', $id, "Modification du client {$data['full_name']}");
        Session::flash('success', 'Fiche client mise à jour.');
        Flight::redirect("/clients/{$id}");
    }

    public function delete(int $id): void
    {
        $model = new Customer();
        $customer = $model->findActiveById($id);
        if (!$customer) {
            Flight::notFound();
            return;
        }

        // RG-10 : suppression logique préservant l'historique des commandes
        $model->softDelete($id);
        (new AuditLog())->log(Session::user()['id'], 'SOFT_DELETE', 'customers', $id, "Archivage du client {$customer['full_name']}");
        Session::flash('success', 'Client archivé (suppression logique effectuée).');
        Flight::redirect('/clients');
    }

    private function readCustomerData(): array
    {
        return [
            'full_name' => Validator::cleanString($_POST['full_name'] ?? '', 150),
            'phone' => Validator::cleanString($_POST['phone'] ?? '', 40),
            'email' => Validator::cleanString($_POST['email'] ?? '', 180),
            'address' => Validator::cleanString($_POST['address'] ?? '', 255),
            'notes' => Validator::cleanString($_POST['notes'] ?? '', 500),
        ];
    }

    private function validateCustomerData(array $data): array
    {
        $errors = [];
        $raw = [
            'full_name' => (string)($_POST['full_name'] ?? ''),
            'phone' => (string)($_POST['phone'] ?? ''),
            'email' => (string)($_POST['email'] ?? ''),
            'address' => (string)($_POST['address'] ?? ''),
            'notes' => (string)($_POST['notes'] ?? ''),
        ];

        if (mb_strlen($raw['full_name']) < 2 || mb_strlen($raw['full_name']) > 150) {
            $errors['full_name'] = 'Le nom doit contenir entre 2 et 150 caractères.';
        }
        if (mb_strlen($raw['phone']) < 6 || mb_strlen($raw['phone']) > 40
            || preg_match('/^\+?[0-9][0-9 ().-]{5,39}$/D', $raw['phone']) !== 1) {
            $errors['phone'] = 'Saisissez un téléphone valide (6 à 40 caractères).';
        }
        if (mb_strlen($raw['email']) > 180 || ($raw['email'] !== '' && !Validator::isValidEmail($raw['email']))) {
            $errors['email'] = 'Saisissez une adresse e-mail valide (180 caractères maximum).';
        }
        if (mb_strlen($raw['address']) > 255) {
            $errors['address'] = 'L’adresse ne peut pas dépasser 255 caractères.';
        }
        if (mb_strlen($raw['notes']) > 500) {
            $errors['notes'] = 'Les notes ne peuvent pas dépasser 500 caractères.';
        }

        return $errors;
    }
}
