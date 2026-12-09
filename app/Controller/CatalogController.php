<?php

declare(strict_types=1);

namespace App\Controller;

use DomainException;
use App\Model\AuditLog;
use App\Model\Category;
use App\Model\Product;
use App\Utils\Session;
use App\Utils\Validator;
use Flight;

class CatalogController
{
    public function index(): void
    {
        $filters = $this->productFilters($_GET);
        $query = [];
        if ($filters['q'] !== '') {
            $query['q'] = $filters['q'];
        }
        if ($filters['category'] !== '') {
            $query['category'] = $filters['category'];
        }
        if ($filters['sort'] !== 'name') {
            $query['sort'] = $filters['sort'];
        }
        if ($filters['dir'] !== 'asc') {
            $query['dir'] = $filters['dir'];
        }

        $canonicalQuery = http_build_query($query);
        $currentQuery = (string) ($_SERVER['QUERY_STRING'] ?? '');
        if ($currentQuery !== $canonicalQuery) {
            Flight::redirect('/produits' . ($canonicalQuery !== '' ? '?' . $canonicalQuery : ''));
            return;
        }

        $categoryId = $filters['category'] !== '' ? (int) $filters['category'] : null;
        Flight::renderView('catalog/index.twig', [
            'products' => (new Product())->allActive(
                $filters['q'],
                $categoryId,
                $filters['sort'],
                $filters['dir']
            ),
            'categories' => (new Category())->allActive(),
            'filters' => $filters,
        ]);
    }

    public function show(int $id): void
    {
        $product = (new Product())->findActiveById($id);
        if (!$product) {
            Flight::notFound();
            return;
        }

        Flight::renderView('catalog/show.twig', ['product' => $product]);
    }

    public function categories(): void
    {
        Flight::renderView('catalog/categories.twig', [
            'categories' => (new Category())->allActive(),
            'can_manage' => Session::hasRole(['gestionnaire', 'administrateur']),
        ]);
    }

    public function trash(): void
    {
        Flight::renderView('catalog/trash.twig', [
            'products' => (new Product())->allTrashed(),
            'categories' => (new Category())->allTrashed(),
        ]);
    }

    public function softDeleteProduct(int $id): void
    {
        $products = new Product();
        $product = $products->findActiveById($id);
        if (!$product) {
            Flight::notFound();
            return;
        }

        try {
            $products->softDelete($id);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect("/produits/{$id}");
            return;
        }

        (new AuditLog())->log(
            (int) Session::user()['id'],
            'SOFT_DELETE',
            'products',
            $id,
            "Produit archivé : {$product['name']}"
        );
        Session::flash('success', 'Produit déplacé dans la corbeille.');
        Flight::redirect('/produits');
    }

    public function restoreProduct(int $id): void
    {
        $products = new Product();
        $product = $products->findTrashedById($id);
        if (!$product) {
            Flight::notFound();
            return;
        }

        $products->restore($id);
        (new AuditLog())->log(
            (int) Session::user()['id'],
            'RESTORE',
            'products',
            $id,
            "Restauration du produit {$product['name']}"
        );
        Session::flash('success', 'Produit restauré dans le catalogue.');
        Flight::redirect('/admin/catalogue/corbeille');
    }

    public function hardDeleteProduct(int $id): void
    {
        $products = new Product();
        $product = $products->findTrashedById($id);
        if (!$product) {
            Flight::notFound();
            return;
        }

        try {
            $products->hardDelete($id);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect('/admin/catalogue/corbeille');
            return;
        }

        (new AuditLog())->log(
            (int) Session::user()['id'],
            'HARD_DELETE',
            'products',
            $id,
            "Suppression définitive du produit {$product['name']}"
        );
        Session::flash('success', 'Produit supprimé définitivement.');
        Flight::redirect('/admin/catalogue/corbeille');
    }

    public function softDeleteCategory(int $id): void
    {
        $categories = new Category();
        $category = $categories->findActiveById($id);
        if (!$category) {
            Flight::notFound();
            return;
        }

        try {
            $categories->softDelete($id);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect('/categories');
            return;
        }

        (new AuditLog())->log(
            (int) Session::user()['id'],
            'SOFT_DELETE',
            'categories',
            $id,
            "Catégorie archivée : {$category['name']}"
        );
        Session::flash('success', 'Catégorie déplacée dans la corbeille.');
        Flight::redirect('/categories');
    }

    public function restoreCategory(int $id): void
    {
        $categories = new Category();
        $category = $categories->findTrashedById($id);
        if (!$category) {
            Flight::notFound();
            return;
        }

        $categories->restore($id);
        (new AuditLog())->log(
            (int) Session::user()['id'],
            'RESTORE',
            'categories',
            $id,
            "Restauration de la catégorie {$category['name']}"
        );
        Session::flash('success', 'Catégorie restaurée.');
        Flight::redirect('/admin/catalogue/corbeille');
    }

    public function hardDeleteCategory(int $id): void
    {
        $categories = new Category();
        $category = $categories->findTrashedById($id);
        if (!$category) {
            Flight::notFound();
            return;
        }

        try {
            $categories->hardDelete($id);
        } catch (DomainException $e) {
            Session::flash('error', $e->getMessage());
            Flight::redirect('/admin/catalogue/corbeille');
            return;
        }

        (new AuditLog())->log(
            (int) Session::user()['id'],
            'HARD_DELETE',
            'categories',
            $id,
            "Suppression définitive de la catégorie {$category['name']}"
        );
        Session::flash('success', 'Catégorie supprimée définitivement.');
        Flight::redirect('/admin/catalogue/corbeille');
    }

    public function createProductForm(): void
    {
        $this->renderProductForm([], false);
    }

    public function storeProduct(): void
    {
        $data = $this->productInput();
        Session::setOldInput($data);

        $category = (new Category())->findActiveById($data['category_id']);
        if (!$this->isValidProduct($data) || !$category) {
            Session::flash('error', 'Veuillez vérifier les champs du produit et choisir une catégorie valide.');
            Flight::redirect('/produits/creer');
            return;
        }

        $productModel = new Product();
        if ($productModel->skuExists($data['sku'])) {
            Session::flash('error', 'Cette référence SKU est déjà utilisée.');
            Flight::redirect('/produits/creer');
            return;
        }

        $id = $productModel->create($data);
        (new AuditLog())->log(
            (int) Session::user()['id'],
            'CREATE',
            'products',
            $id,
            "Création du produit {$data['name']}"
        );
        Session::flash('success', 'Produit créé avec succès.');
        Flight::redirect("/produits/{$id}");
    }

    public function editProductForm(int $id): void
    {
        $product = (new Product())->findActiveById($id);
        if (!$product) {
            Flight::notFound();
            return;
        }

        $this->renderProductForm($product, true);
    }

    public function updateProduct(int $id): void
    {
        $productModel = new Product();
        $product = $productModel->findActiveById($id);
        if (!$product) {
            Flight::notFound();
            return;
        }

        $data = $this->productInput();
        Session::setOldInput($data);

        $category = (new Category())->findActiveById($data['category_id']);
        if (!$this->isValidProduct($data) || !$category) {
            Session::flash('error', 'Veuillez vérifier les champs du produit et choisir une catégorie valide.');
            Flight::redirect("/produits/{$id}/modifier");
            return;
        }

        if ($productModel->skuExists($data['sku'], $id)) {
            Session::flash('error', 'Cette référence SKU est déjà utilisée.');
            Flight::redirect("/produits/{$id}/modifier");
            return;
        }

        $productModel->update($id, $data);
        (new AuditLog())->log(
            (int) Session::user()['id'],
            'UPDATE',
            'products',
            $id,
            "Modification du produit {$data['name']}"
        );
        Session::flash('success', 'Produit mis à jour.');
        Flight::redirect("/produits/{$id}");
    }

    public function createCategoryForm(): void
    {
        $this->renderCategoryForm([], false);
    }

    public function storeCategory(): void
    {
        $data = $this->categoryInput();
        Session::setOldInput($data);

        if (mb_strlen($data['name']) < 2) {
            Session::flash('error', 'Le nom de la catégorie doit contenir au moins 2 caractères.');
            Flight::redirect('/categories/creer');
            return;
        }

        $categoryModel = new Category();
        if ($categoryModel->nameExists($data['name'])) {
            Session::flash('error', 'Une catégorie porte déjà ce nom.');
            Flight::redirect('/categories/creer');
            return;
        }

        $id = $categoryModel->create($data['name'], $data['description']);
        (new AuditLog())->log(
            (int) Session::user()['id'],
            'CREATE',
            'categories',
            $id,
            "Création de la catégorie {$data['name']}"
        );
        Session::flash('success', 'Catégorie créée avec succès.');
        Flight::redirect('/categories');
    }

    public function editCategoryForm(int $id): void
    {
        $category = (new Category())->findActiveById($id);
        if (!$category) {
            Flight::notFound();
            return;
        }

        $this->renderCategoryForm($category, true);
    }

    public function updateCategory(int $id): void
    {
        $categoryModel = new Category();
        if (!$categoryModel->findActiveById($id)) {
            Flight::notFound();
            return;
        }

        $data = $this->categoryInput();
        Session::setOldInput($data);

        if (mb_strlen($data['name']) < 2) {
            Session::flash('error', 'Le nom de la catégorie doit contenir au moins 2 caractères.');
            Flight::redirect("/categories/{$id}/modifier");
            return;
        }

        if ($categoryModel->nameExists($data['name'], $id)) {
            Session::flash('error', 'Une catégorie porte déjà ce nom.');
            Flight::redirect("/categories/{$id}/modifier");
            return;
        }

        $categoryModel->update($id, $data['name'], $data['description']);
        (new AuditLog())->log(
            (int) Session::user()['id'],
            'UPDATE',
            'categories',
            $id,
            "Modification de la catégorie {$data['name']}"
        );
        Session::flash('success', 'Catégorie mise à jour.');
        Flight::redirect('/categories');
    }

    /**
     * @param array<string,mixed> $product
     */
    private function renderProductForm(array $product, bool $isEdit): void
    {
        $old = Session::getOldInput();
        Flight::renderView('catalog/form.twig', [
            'product' => $old ?: $product,
            'categories' => (new Category())->allActive(),
            'is_edit' => $isEdit,
        ]);
    }

    /**
     * @param array<string,mixed> $category
     */
    private function renderCategoryForm(array $category, bool $isEdit): void
    {
        $old = Session::getOldInput();
        Flight::renderView('catalog/category_form.twig', [
            'category' => $old ?: $category,
            'is_edit' => $isEdit,
        ]);
    }

    /**
     * @return array{category_id:int,sku:string,name:string,description:?string,size:string,color:string,price:float,stock:int}
     */
    private function productInput(): array
    {
        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
        $price = $_POST['price'] ?? null;
        $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
        $description = $this->cleanPostString('description', 1000);

        return [
            'category_id' => $categoryId !== false ? (int) $categoryId : 0,
            'sku' => $this->cleanPostString('sku', 50),
            'name' => $this->cleanPostString('name', 150),
            'description' => $description !== '' ? $description : null,
            'size' => $this->cleanPostString('size', 30),
            'color' => $this->cleanPostString('color', 50),
            'price' => is_string($price) && is_numeric($price) ? (float) $price : -1.0,
            'stock' => $stock !== false ? (int) $stock : -1,
        ];
    }

    /**
     * @param array{category_id:int,sku:string,name:string,description:?string,size:string,color:string,price:float,stock:int} $data
     */
    private function isValidProduct(array $data): bool
    {
        return Validator::isPositiveInt($data['category_id'])
            && mb_strlen($data['sku']) >= 2
            && mb_strlen($data['name']) >= 2
            && mb_strlen($data['size']) >= 1
            && mb_strlen($data['color']) >= 1
            && Validator::isNonNegativeFloat($data['price'])
            && is_finite($data['price'])
            && Validator::isNonNegativeInt($data['stock']);
    }

    /**
     * @return array{name:string,description:?string}
     */
    private function categoryInput(): array
    {
        $name = $this->cleanPostString('name', 100);
        $description = $this->cleanPostString('description', 1000);

        return [
            'name' => $name,
            'description' => $description !== '' ? $description : null,
        ];
    }

    private function cleanPostString(string $key, int $maxLength): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? Validator::cleanString($value, $maxLength) : '';
    }

    /**
     * @param array<string,mixed> $input
     * @return array{q:string,category:string,sort:string,dir:string}
     */
    private function productFilters(array $input): array
    {
        $search = $input['q'] ?? '';
        $category = $input['category'] ?? '';
        $sort = $input['sort'] ?? 'name';
        $direction = $input['dir'] ?? 'asc';

        $validCategory = is_string($category)
            ? filter_var($category, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $validSorts = ['name', 'price', 'created_at', 'id', 'category'];

        return [
            'q' => is_string($search) ? Validator::cleanString($search, 100) : '',
            'category' => $validCategory !== false ? (string) $validCategory : '',
            'sort' => is_string($sort) && in_array($sort, $validSorts, true) ? $sort : 'name',
            'dir' => is_string($direction) && strtolower($direction) === 'desc' ? 'desc' : 'asc',
        ];
    }
}
