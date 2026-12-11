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
        $summary = (new Order())->summary($onlyUserId, $search, $status, $dateFrom, $dateTo);

        // Partie de l'adresse commune aux liens de tri et de pagination (filtres non vides uniquement)
        $baseQuery = http_build_query(array_filter([
            'q' => $search,
            'status' => $status,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ], fn($value) => $value !== ''));

        Flight::renderView('orders/index.twig', [
            'pagination' => $result,
            'summary' => $summary,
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

        $user = Session::user();
        $statusHistory = $this->canViewStatusHistory($user)
            ? (new Order())->statusHistory($id)
            : [];

        Flight::renderView('orders/show.twig', [
            'order' => $order,
            'statuses' => Order::STATUSES,
            'can_modify' => $this->canModify($order),
            'next_status' => Order::NEXT_STATUS[$order['status']] ?? null,
            'status_history' => $statusHistory,
            'can_view_status_history' => $this->canViewStatusHistory($user),
        ]);
    }

    public function createForm(): void
    {
        // Saisie précédente si le formulaire a été refusé (sinon tableau vide)
        $old = Session::getOldInput();
        $fieldErrors = Session::getFieldErrors();

        $lines = isset($old['lines']) && is_array($old['lines']) && $old['lines'] !== []
            ? array_values($old['lines'])
            : [['product_id' => '', 'quantity' => 1]];
        $products = (new Order())->availableProducts();
        $lines = $this->withLineStocks($lines, $products);

        // Client présélectionné : saisie précédente, sinon ?customer_id=... (lien de la fiche client)
        $selectedCustomer = (int)($old['customer_id'] ?? $_GET['customer_id'] ?? 0);

        Flight::renderView('orders/form.twig', [
            'is_edit' => false,
            'customers' => (new Customer())->allActive(),
            'products' => $products,
            'selected_customer' => $selectedCustomer,
            'lines' => $lines,
            'notes' => $old['notes'] ?? '',
            'field_errors' => $fieldErrors,
            'submission_token' => Session::getOrCreateFormToken('order_create'),
        ]);
    }

    public function store(): void
    {
        $user = Session::user();
        $submissionToken = (string)($_POST['submission_token'] ?? '');

        if (!Session::isFormTokenValid('order_create', $submissionToken)) {
            Session::flash('error', 'Le formulaire de commande a expiré. Rechargez la page avant de réessayer.');
            Flight::redirect('/commandes/creer');
            return;
        }

        $existingId = Session::getFormTokenResult('order_create', $submissionToken);
        if ($existingId !== null) {
            Session::flash('error', 'Cette commande a déjà été enregistrée.');
            Flight::redirect("/commandes/{$existingId}");
            return;
        }

        $customerId = (int)($_POST['customer_id'] ?? 0);
        $rawNotes = (string)($_POST['notes'] ?? '');
        $notes = Validator::cleanString($rawNotes, 500);
        $lines = $this->readLines();

        // On garde la saisie pour la réafficher en cas d'erreur
        Session::setOldInput([
            'customer_id' => $customerId,
            'notes' => $notes,
            'lines' => $lines,
        ]);

        $fieldErrors = [];
        if (!Validator::isPositiveInt($customerId)) {
            $fieldErrors['customer_id'] = 'Choisissez un client.';
        }
        if ($lines === []) {
            $fieldErrors['lines'] = 'Ajoutez au moins un article.';
        }
        if (mb_strlen($rawNotes) > 500) {
            $fieldErrors['notes'] = 'Les notes ne peuvent pas dépasser 500 caractères.';
        }

        $availableProducts = (new Order())->availableProducts();
        $cleanLines = $this->validateLines($lines, $availableProducts, $fieldErrors);
        if ($fieldErrors !== []) {
            Session::setFieldErrors($fieldErrors);
            Session::flash('error', 'Veuillez corriger les champs indiqués.');
            Flight::redirect('/commandes/creer');
            return;
        }

        // Le modèle vérifie le stock, copie les prix, calcule le total (transaction)
        try {
            $orderId = (new Order())->createOrderAtomic($customerId, (int)$user['id'], $cleanLines, $notes);
        } catch (DomainException $e) {
            Session::setFieldErrors(['lines' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
            Flight::redirect('/commandes/creer');
            return;
        }

        Session::getOldInput(); // succès : on efface la saisie mémorisée
        Session::getFieldErrors();
        Session::rememberFormTokenResult('order_create', $submissionToken, $orderId);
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
        $fieldErrors = Session::getFieldErrors();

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
        $products = (new Order())->availableProducts($keep);
        $lines = $this->withLineStocks($lines, $products);

        Flight::renderView('orders/form.twig', [
            'is_edit' => true,
            'order' => $order,
            'products' => $products,
            'lines' => $lines,
            'notes' => $old['notes'] ?? ($order['notes'] ?? ''),
            'field_errors' => $fieldErrors,
        ]);
    }

    public function update(int $id): void
    {
        $order = $this->loadEditableOrder($id);
        if ($order === null) {
            return;
        }
        $user = Session::user();

        $rawNotes = (string)($_POST['notes'] ?? '');
        $notes = Validator::cleanString($rawNotes, 500);
        $lines = $this->readLines();
        Session::setOldInput(['notes' => $notes, 'lines' => $lines]);

        $fieldErrors = [];
        if ($lines === []) {
            $fieldErrors['lines'] = 'Ajoutez au moins un article.';
        }
        if (mb_strlen($rawNotes) > 500) {
            $fieldErrors['notes'] = 'Les notes ne peuvent pas dépasser 500 caractères.';
        }

        $keep = [];
        foreach ($order['items'] as $item) {
            $keep[(int)$item['product_id']] = (int)$item['quantity'];
        }
        $cleanLines = $this->validateLines($lines, (new Order())->availableProducts($keep), $fieldErrors);
        if ($fieldErrors !== []) {
            Session::setFieldErrors($fieldErrors);
            Session::flash('error', 'Veuillez corriger les champs indiqués.');
            Flight::redirect("/commandes/{$id}/modifier");
            return;
        }

        try {
            (new Order())->updateLinesAtomic($id, $cleanLines, $notes);
        } catch (DomainException $e) {
            Session::setFieldErrors(['lines' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
            Flight::redirect("/commandes/{$id}/modifier");
            return;
        }

        Session::getOldInput();
        Session::getFieldErrors();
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
            $model->updateStatus($id, $next, (int)Session::user()['id']);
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
            $model->cancelOrderAtomic($id, (int)Session::user()['id']);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect("/commandes/{$id}");
            return;
        }

        (new AuditLog())->log((int)Session::user()['id'], 'CANCEL', 'orders', $id, "Annulation de {$order['reference']}");
        Session::flash('success', 'Commande annulée, stock restitué.');
        Flight::redirect("/commandes/{$id}");
    }

    public function trash(): void
    {
        Flight::renderView('orders/trash.twig', [
            'orders' => (new Order())->listDeleted(),
            'statuses' => Order::STATUSES,
        ]);
    }

    public function softDelete(int $id): void
    {
        $model = new Order();
        $order = $model->findById($id);
        if (!$order) {
            Flight::notFound();
            return;
        }

        try {
            $model->softDelete($id);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect("/commandes/{$id}");
            return;
        }

        (new AuditLog())->log((int)Session::user()['id'], 'SOFT_DELETE', 'orders', $id, "Suppression logique de {$order['reference']}");
        Session::flash('success', 'Commande supprimée de la liste active.');
        Flight::redirect('/commandes');
    }

    public function restore(int $id): void
    {
        $model = new Order();
        $order = $model->findDeletedById($id);
        if (!$order) {
            Flight::notFound();
            return;
        }

        $model->restore($id);
        (new AuditLog())->log((int)Session::user()['id'], 'RESTORE', 'orders', $id, "Restauration de {$order['reference']}");
        Session::flash('success', 'Commande restaurée.');
        Flight::redirect('/commandes/corbeille');
    }

    public function hardDelete(int $id): void
    {
        $model = new Order();
        $order = $model->findDeletedById($id);
        if (!$order) {
            Flight::notFound();
            return;
        }

        try {
            $model->hardDelete($id);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect('/commandes/corbeille');
            return;
        }

        (new AuditLog())->log((int)Session::user()['id'], 'HARD_DELETE', 'orders', $id, "Suppression définitive de {$order['reference']}");
        Session::flash('success', 'Commande supprimée définitivement.');
        Flight::redirect('/commandes/corbeille');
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

    private function canViewStatusHistory(?array $user): bool
    {
        return $user !== null
            && in_array($user['role'], ['gestionnaire', 'administrateur'], true);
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

    /** Lit les lignes telles qu'elles ont été envoyées, même si le produit est vide. */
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
            $lines[] = [
                'product_id' => $raw['product_id'] ?? '',
                'quantity' => $raw['quantity'] ?? '',
            ];
        }
        return $lines;
    }

    private function withLineStocks(array $lines, array $products): array
    {
        $stocks = [];
        foreach ($products as $product) {
            $stocks[(int)$product['id']] = (int)$product['stock'];
        }

        foreach ($lines as &$line) {
            $productId = (int)($line['product_id'] ?? 0);
            $line['stock'] = $stocks[$productId] ?? '';
        }
        unset($line);
        return $lines;
    }

    /** Vérifie les lignes et renseigne les erreurs au niveau de chaque champ. */
    private function validateLines(array $lines, array $products, array &$fieldErrors): ?array
    {
        $clean = [];
        $available = [];
        foreach ($products as $product) {
            $available[(int)$product['id']] = $product;
        }

        $totals = [];
        foreach ($lines as $index => $line) {
            $productId = $line['product_id'];
            $quantity = $line['quantity'];
            if (!Validator::isPositiveInt($productId)) {
                $fieldErrors["lines.{$index}.product_id"] = 'Choisissez un produit.';
            } elseif (!isset($available[(int)$productId])
                || (int)$available[(int)$productId]['is_archived'] === 1
                || $available[(int)$productId]['deleted_at'] !== null) {
                $fieldErrors["lines.{$index}.product_id"] = 'Ce produit n’est plus disponible.';
            }
            if (!Validator::isPositiveInt($quantity)) {
                $fieldErrors["lines.{$index}.quantity"] = 'La quantité doit être un entier supérieur ou égal à 1.';
            }

            if (Validator::isPositiveInt($productId) && Validator::isPositiveInt($quantity)) {
                $totals[(int)$productId] = ($totals[(int)$productId] ?? 0) + (int)$quantity;
            }
            $clean[] = [
                'product_id' => (int)$productId,
                'quantity' => (int)$quantity,
            ];
        }

        foreach ($lines as $index => $line) {
            $productId = (int)$line['product_id'];
            if (!isset($available[$productId]) || !isset($totals[$productId])) {
                continue;
            }
            if ($totals[$productId] > (int)$available[$productId]['stock']) {
                $fieldErrors["lines.{$index}.quantity"] = 'La quantité totale dépasse le stock disponible (' . $available[$productId]['stock'] . ').';
            }
        }

        if ($fieldErrors !== []) {
            return null;
        }
        return $clean;
    }

    public static function cleanDate(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $matches) !== 1) {
            return '';
        }

        return checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]) ? $value : '';
    }
}