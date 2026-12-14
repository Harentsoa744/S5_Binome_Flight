<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\ProduitModel;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class ProduitModelTest extends TestCase
{
    private SimplePdo $db;
    private ProduitModel $model;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->query(
            'CREATE TABLE categories (id INTEGER PRIMARY KEY, nom TEXT NOT NULL)'
        );
        $this->db->query(
            'CREATE TABLE produits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                description TEXT NULL,
                prix REAL NOT NULL,
                categorie_id INTEGER NULL,
                image TEXT NULL,
                disponible INTEGER NOT NULL,
                stock INTEGER NOT NULL DEFAULT 0,
                deleted_at TEXT NULL
            )'
        );
        $this->db->query("INSERT INTO categories (id, nom) VALUES (1, 'Plats')");
        $this->db->query(
            'CREATE TABLE order_lines (
                id INTEGER PRIMARY KEY,
                product_id INTEGER NULL,
                product_name TEXT NOT NULL,
                quantity INTEGER NOT NULL,
                unit_price REAL NOT NULL
            )'
        );
        $this->model = new ProduitModel($this->db);
    }

    public function testPaginationReturnsImagesAndClampsOutOfRangePages(): void
    {
        for ($id = 1; $id <= 3; $id++) {
            $stmt = $this->db->prepare(
                'INSERT INTO produits (nom, prix, categorie_id, image, disponible)
                 VALUES (:nom, 1000, 1, :image, 1)'
            );
            $stmt->execute([':nom' => 'Produit ' . $id, ':image' => 'produits/' . $id . '.jpg']);
        }

        $page = $this->model->trouverPage(99, 2);

        self::assertSame(3, $page['total']);
        self::assertSame(2, $page['page']);
        self::assertSame(2, $page['pages']);
        self::assertCount(1, $page['produits']);
        self::assertSame('produits/3.jpg', $page['produits'][0]['image']);
    }

    public function testDetailLookupReturnsNullWhenProductDoesNotExist(): void
    {
        self::assertNull($this->model->trouverDetailParId(404));
    }

    public function testPublicPaginationOnlyListsAvailableProducts(): void
    {
        foreach ([['Disponible', 1], ['Masqué', 0]] as [$nom, $disponible]) {
            $stmt = $this->db->prepare(
                'INSERT INTO produits (nom, prix, categorie_id, disponible)
                 VALUES (:nom, 1000, 1, :disponible)'
            );
            $stmt->execute([':nom' => $nom, ':disponible' => $disponible]);
        }

        $catalogue = $this->model->trouverPage(1);
        self::assertSame(1, $catalogue['total']);
        self::assertSame('Disponible', $catalogue['produits'][0]['nom']);
        self::assertCount(2, $this->model->trouverTous());
    }

    public function testChangingAvailabilityKeepsProductInDatabase(): void
    {
        $this->model->creer([
            'nom' => 'Produit',
            'description' => '',
            'prix' => 1000.0,
            'categorie_id' => 1,
            'image' => null,
            'disponible' => 1,
            'stock' => 10,
        ]);

        self::assertTrue($this->model->changerDisponibilite(1, 0));
        $produit = $this->model->trouverParId(1);
        self::assertNotNull($produit);
        self::assertSame(0, $produit['disponible']);
        self::assertSame(0, $this->model->trouverPage(1)['total']);
        self::assertCount(1, $this->model->trouverTous());
    }

    public function testSearchCategorySortAndTotals(): void
    {
        $this->db->exec("INSERT INTO categories (id, nom) VALUES (2, 'Boissons')");
        $produits = [
            ['Ravitoto', 'Plat traditionnel', 12000.0, 1],
            ['Pizza', 'Fromage et tomate', 9000.0, 1],
            ['Jus', 'Fruit frais', 3000.0, 2],
            ['Thé', 'Boisson chaude', 2500.0, 2],
        ];
        $stmt = $this->db->prepare(
            'INSERT INTO produits (nom, description, prix, categorie_id, disponible)
             VALUES (:nom, :description, :prix, :categorie_id, 1)'
        );
        foreach ($produits as [$nom, $description, $prix, $categorie]) {
            $stmt->execute([
                ':nom' => $nom,
                ':description' => $description,
                ':prix' => $prix,
                ':categorie_id' => $categorie,
            ]);
        }

        $recherche = $this->model->trouverPage(1, 8, true, 'frais');
        self::assertSame(1, $recherche['total']);
        self::assertSame('Jus', $recherche['produits'][0]['nom']);

        $categorie = $this->model->trouverPage(1, 2, true, '', 2);
        self::assertSame(2, $categorie['total']);
        self::assertSame(1, $categorie['pages']);

        $prixAsc = $this->model->trouverPage(1, 8, true, '', null, 'prix', 'asc');
        self::assertSame('Thé', $prixAsc['produits'][0]['nom']);
        $prixDesc = $this->model->trouverPage(1, 8, true, '', null, 'prix', 'desc');
        self::assertSame('Ravitoto', $prixDesc['produits'][0]['nom']);

        $defaut = $this->model->trouverPage(1, 8, true, '', null, 'prix; DROP TABLE produits', 'asc');
        self::assertSame(4, $defaut['total']);
        self::assertCount(4, $this->model->trouverTous());
        self::assertSame([], $this->model->trouverPage(1, 8, true, 'introuvable')['produits']);
    }

    public function testLogicalDeletionFiltersListsAndHardDeleteRules(): void
    {
        $this->model->creer([
            'nom' => 'Produit corbeille',
            'description' => '',
            'prix' => 5000.0,
            'categorie_id' => 1,
            'image' => null,
            'disponible' => 1,
            'stock' => 5,
        ]);

        self::assertTrue($this->model->supprimerLogiquement(1));
        self::assertNull($this->model->trouverDetailParId(1));
        self::assertSame(0, $this->model->trouverPage(1)['total']);
        self::assertCount(0, $this->model->trouverTous());
        self::assertCount(1, $this->model->trouverCorbeilleProduits());

        self::assertTrue($this->model->restaurer(1));
        self::assertNotNull($this->model->trouverDetailParId(1));

        self::assertTrue($this->model->supprimerLogiquement(1));
        $this->db->exec("INSERT INTO order_lines (product_id, product_name, quantity, unit_price)
                         VALUES (1, 'Produit corbeille', 1, 5000)");
        self::assertIsString($this->model->supprimerDefinitivement(1));

        $this->db->exec('DELETE FROM order_lines');
        self::assertTrue($this->model->supprimerDefinitivement(1));
    }

    public function testCreateAndUpdatePersistProductImage(): void
    {
        $this->model->creer([
            'nom' => 'Ravitoto',
            'description' => 'Plat traditionnel',
            'prix' => 12000.0,
            'categorie_id' => 1,
            'image' => 'produits/ravitoto.jpg',
            'disponible' => 1,
            'stock' => 10,
        ]);
        $produit = $this->model->trouverParId(1);
        self::assertNotNull($produit);
        self::assertSame('produits/ravitoto.jpg', $produit['image']);

        $this->model->modifier(1, [
            'nom' => 'Ravitoto spécial',
            'description' => 'Avec accompagnement',
            'prix' => 14000.0,
            'categorie_id' => 1,
            'image' => 'produits/ravitoto-special.jpg',
            'disponible' => 0,
            'stock' => 10,
        ]);

        $produitModifie = $this->model->trouverParId(1);
        self::assertNotNull($produitModifie);
        self::assertSame('produits/ravitoto-special.jpg', $produitModifie['image']);
        self::assertSame('Ravitoto spécial', $produitModifie['nom']);

        $detail = $this->model->trouverDetailParId(1);
        self::assertNotNull($detail);
        self::assertSame('Plats', $detail['categorie']);
        self::assertSame('produits/ravitoto-special.jpg', $detail['image']);
    }
}
