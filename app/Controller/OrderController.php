<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AuditLog;
use App\Model\Customer;
use App\Model\Order;
use App\Utils\Session;
use App\Utils\Validator;
use DomainException;
use Flight;

class OrderController
{
        public function index(): void
    {
        $user = Session::user();

        $search = Validator::cleanString($_GET['q'] ?? '', 100);
        $status = Validator::cleanString($_GET['status'] ?? '', 20);
        if (!array_key_exists($status, Order::STATUSES)) {
            $status = '';
        }
        $dateFrom = $this->cleanDate((string)($_GET['date_from'] ?? ''));
        $dateTo = $this->cleanDate((string)($_GET['date_to'] ?? ''));
        // Si les deux dates sont inversées, on les remet dans l'ordre
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $sort = Validator::cleanString($_GET['sort'] ?? 'created_at', 30);
        $dir = Validator::cleanString($_GET['dir'] ?? 'DESC', 4);
        $dir = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        $page = max(1, (int)($_GET['page'] ?? 1));

        // Un simple utilisateur ne voit que ses commandes
        $onlyUserId = $user['role'] === 'utilisateur' ? (int)$user['id'] : null;

        $result = (new Order())->paginate($onlyUserId, $search, $status, $sort, $dir, $page, 10, $dateFrom, $dateTo);

        // Partie de l'adresse commune aux liens de tri et de pagination (filtres non vides uniquement)
        $baseQuery = http_build_query(array_filter([
            'q' => $search,
            'status' => $status,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ], fn($value) => $value !== ''));

        Flight::renderView('orders/index.twig', [
            'pagination' => $result,
            'statuses' => Order::STATUSES,
            'has_filters' => $baseQuery !== '',
            'base_query' => $baseQuery,
            'filters' => [
                'q' => $search,
                'status' => $status,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    public function show(int $id): void
    {
        $order = (new Order())->findById($id);

        if (!$order) {
            Flight::notFound();
            return;
        }
        if (!$this->canView($order)) {
            $this->forbid();
            return;
        }

        Flight::renderView('orders/show.twig', [
            'order' => $order,
            'statuses' => Order::STATUSES,
            'can_modify' => $this->canModify($order),
            'next_status' => Order::NEXT_STATUS[$order['status']] ?? null,
        ]);
    }

    public function createForm(): void
    {
        // Saisie précédente si le formulaire a été refusé (sinon tableau vide)
        $old = Session::getOldInput();

        $lines = isset($old['lines']) && is_array($old['lines']) && $old['lines'] !== []
            ? array_values($old['lines'])
            : [['product_id' => '', 'quantity' => 1]];

        // Client présélectionné : saisie précédente, sinon ?customer_id=... (lien de la fiche client)
        $selectedCustomer = (int)($old['customer_id'] ?? $_GET['customer_id'] ?? 0);

        Flight::renderView('orders/form.twig', [
            'is_edit' => false,
            'customers' => (new Customer())->allActive(),
            'products' => (new Order())->availableProducts(),
            'selected_customer' => $selectedCustomer,
            'lines' => $lines,
            'notes' => $old['notes'] ?? '',
        ]);
    }

    public function store(): void
    {
        $user = Session::user();

        $customerId = (int)($_POST['customer_id'] ?? 0);
        $notes = Validator::cleanString($_POST['notes'] ?? '', 500);
        $lines = $this->readLines();

        // On garde la saisie pour la réafficher en cas d'erreur
        Session::setOldInput([
            'customer_id' => $customerId,
            'notes' => $notes,
            'lines' => $lines,
        ]);

        if (!Validator::isPositiveInt($customerId)) {
            Session::flash('error', 'Veuillez choisir un client.');
            Flight::redirect('/commandes/creer');
            return;
        }
        if ($lines === []) {
            Session::flash('error', 'La commande doit contenir au moins un article.');
            Flight::redirect('/commandes/creer');
            return;
        }
        $cleanLines = $this->validateLines($lines);
        if ($cleanLines === null) {
            Flight::redirect('/commandes/creer');
            return;
        }

        // Le modèle vérifie le stock, copie les prix, calcule le total (transaction)
        try {
            $orderId = (new Order())->createOrderAtomic($customerId, (int)$user['id'], $cleanLines, $notes);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect('/commandes/creer');
            return;
        }

        Session::getOldInput(); // succès : on efface la saisie mémorisée
        (new AuditLog())->log((int)$user['id'], 'CREATE', 'orders', $orderId, 'Création d\'une commande');
        Session::flash('success', 'Commande créée avec succès.');
        Flight::redirect("/commandes/{$orderId}");
    }

    public function editForm(int $id): void
    {
        $order = $this->loadEditableOrder($id);
        if ($order === null) {
            return;
        }

        $old = Session::getOldInput();

        // Lignes actuelles de la commande + quantités déjà réservées
        $current = [];
        $keep = [];
        foreach ($order['items'] as $item) {
            $current[] = ['product_id' => $item['product_id'], 'quantity' => $item['quantity']];
            $keep[(int)$item['product_id']] = (int)$item['quantity'];
        }

        $lines = isset($old['lines']) && is_array($old['lines']) && $old['lines'] !== []
            ? array_values($old['lines'])
            : $current;

        Flight::renderView('orders/form.twig', [
            'is_edit' => true,
            'order' => $order,
            'products' => (new Order())->availableProducts($keep),
            'lines' => $lines,
            'notes' => $old['notes'] ?? ($order['notes'] ?? ''),
        ]);
    }

    public function update(int $id): void
    {
        $order = $this->loadEditableOrder($id);
        if ($order === null) {
            return;
        }
        $user = Session::user();

        $notes = Validator::cleanString($_POST['notes'] ?? '', 500);
        $lines = $this->readLines();
        Session::setOldInput(['notes' => $notes, 'lines' => $lines]);

        if ($lines === []) {
            Session::flash('error', 'La commande doit contenir au moins un article.');
            Flight::redirect("/commandes/{$id}/modifier");
            return;
        }
        $cleanLines = $this->validateLines($lines);
        if ($cleanLines === null) {
            Flight::redirect("/commandes/{$id}/modifier");
            return;
        }

        try {
            (new Order())->updateLinesAtomic($id, $cleanLines, $notes);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect("/commandes/{$id}/modifier");
            return;
        }

        Session::getOldInput();
        (new AuditLog())->log((int)$user['id'], 'UPDATE', 'orders', $id, "Modification des lignes de {$order['reference']}");
        Session::flash('success', 'Commande modifiée, total et stock recalculés.');
        Flight::redirect("/commandes/{$id}");
    }

    public function changeStatus(int $id): void
    {
        $model = new Order();
        $order = $model->findById($id);
        if (!$order) {
            Flight::notFound();
            return;
        }

        $next = Order::NEXT_STATUS[$order['status']] ?? null;
        if ($next === null) {
            Session::flash('error', 'Cette commande ne peut plus changer de statut.');
            Flight::redirect("/commandes/{$id}");
            return;
        }

        try {
            $model->updateStatus($id, $next);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect("/commandes/{$id}");
            return;
        }

        (new AuditLog())->log((int)Session::user()['id'], 'STATUS', 'orders', $id, "{$order['reference']} : {$order['status']} → {$next}");
        Session::flash('success', 'Statut mis à jour : ' . Order::STATUSES[$next] . '.');
        Flight::redirect("/commandes/{$id}");
    }

    public function cancel(int $id): void
    {
        $model = new Order();
        $order = $model->findById($id);
        if (!$order) {
            Flight::notFound();
            return;
        }

        try {
            $model->cancelOrderAtomic($id);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect("/commandes/{$id}");
            return;
        }

        (new AuditLog())->log((int)Session::user()['id'], 'CANCEL', 'orders', $id, "Annulation de {$order['reference']}");
        Session::flash('success', 'Commande annulée, stock restitué.');
        Flight::redirect("/commandes/{$id}");
    }

    // ----- Méthodes privées -----

    /** Un simple utilisateur ne voit que ses commandes. */
    private function canView(array $order): bool
    {
        $user = Session::user();
        return $user['role'] !== 'utilisateur' || (int)$order['user_id'] === (int)$user['id'];
    }

    /** Qui peut modifier : l'auteur, ou un gestionnaire/administrateur. */
    private function canModify(array $order): bool
    {
        $user = Session::user();
        return in_array($user['role'], ['gestionnaire', 'administrateur'], true)
            || (int)$order['user_id'] === (int)$user['id'];
    }

    private function forbid(): void
    {
        http_response_code(403);
        Flight::renderView('errors/403.twig');
    }

    /**
     * Charge une commande à modifier. Retourne null (et prépare la réponse) si :
     * introuvable, interdite ou pas « En attente ».
     */
    private function loadEditableOrder(int $id): ?array
    {
        $order = (new Order())->findById($id);
        if (!$order) {
            Flight::notFound();
            return null;
        }
        if (!$this->canModify($order)) {
            $this->forbid();
            return null;
        }
        if ($order['status'] !== 'en_attente') {
            Session::flash('error', 'Seule une commande « En attente » peut être modifiée.');
            Flight::redirect("/commandes/{$id}");
            return null;
        }
        return $order;
    }

    /** Lit $_POST['lines'] et ignore les lignes sans produit. */
    private function readLines(): array
    {
        $lines = [];
        $rawLines = $_POST['lines'] ?? [];
        if (!is_array($rawLines)) {
            return [];
        }
        foreach ($rawLines as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $productId = $raw['product_id'] ?? '';
            if ($productId === '') {
                continue;
            }
            $lines[] = [
                'product_id' => $productId,
                'quantity' => $raw['quantity'] ?? '',
            ];
        }
        return $lines;
    }

    /** Vérifie les lignes. Retourne les lignes en entiers, ou null (avec message d'erreur). */
    private function validateLines(array $lines): ?array
    {
        $clean = [];
        foreach ($lines as $line) {
            if (!Validator::isPositiveInt($line['product_id']) || !Validator::isPositiveInt($line['quantity'])) {
                Session::flash('error', 'Chaque article doit avoir un produit et une quantité entière supérieure à zéro.');
                return null;
            }
            $clean[] = [
                'product_id' => (int)$line['product_id'],
                'quantity' => (int)$line['quantity'],
            ];
        }
        return $clean;
    }

    private function cleanDate(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $matches) !== 1) {
            return '';
        }

        return checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]) ? $value : '';
    }
}