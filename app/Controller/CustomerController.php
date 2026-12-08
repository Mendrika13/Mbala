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
        ]);
    }

    public function store(): void
    {
        $data = [
            'full_name' => Validator::cleanString($_POST['full_name'] ?? '', 150),
            'phone' => Validator::cleanString($_POST['phone'] ?? '', 40),
            'email' => Validator::cleanString($_POST['email'] ?? '', 180),
            'address' => Validator::cleanString($_POST['address'] ?? '', 255),
            'notes' => Validator::cleanString($_POST['notes'] ?? '', 500),
        ];
        Session::setOldInput($data);

        if (mb_strlen($data['full_name']) < 2) {
            Session::flash('error', 'Le nom du client est obligatoire (2 caractères minimum).');
            Flight::redirect('/clients/creer');
            return;
        }
        if (mb_strlen($data['phone']) < 6) {
            Session::flash('error', 'Un numéro de téléphone valide est obligatoire.');
            Flight::redirect('/clients/creer');
            return;
        }
        if ($data['email'] !== '' && !Validator::isValidEmail($data['email'])) {
            Session::flash('error', "Le format de l'adresse e-mail est invalide.");
            Flight::redirect('/clients/creer');
            return;
        }

        $id = (new Customer())->create($data);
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

        $data = [
            'full_name' => Validator::cleanString($_POST['full_name'] ?? '', 150),
            'phone' => Validator::cleanString($_POST['phone'] ?? '', 40),
            'email' => Validator::cleanString($_POST['email'] ?? '', 180),
            'address' => Validator::cleanString($_POST['address'] ?? '', 255),
            'notes' => Validator::cleanString($_POST['notes'] ?? '', 500),
        ];
        Session::setOldInput($data);

        if (mb_strlen($data['full_name']) < 2 || mb_strlen($data['phone']) < 6) {
            Session::flash('error', 'Veuillez renseigner un nom et un téléphone valides.');
            Flight::redirect("/clients/{$id}/modifier");
            return;
        }
        if ($data['email'] !== '' && !Validator::isValidEmail($data['email'])) {
            Session::flash('error', "Le format de l'adresse e-mail est invalide.");
            Flight::redirect("/clients/{$id}/modifier");
            return;
        }

        $model->update($id, $data);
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
}
