<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\CommandeModel;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class CommandeModelTest extends TestCase
{
    private SimplePdo $db;
    private CommandeModel $model;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->exec(
            'CREATE TABLE utilisateurs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE produits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                prix REAL NOT NULL,
                disponible INTEGER NOT NULL
            )'
        );
        $this->db->exec(
            "INSERT INTO utilisateurs (id, nom, email) VALUES
                (1, 'Client 1', 'client1@example.test'),
                (2, 'Client 2', 'client2@example.test')"
        );
        $this->db->exec(
            "INSERT INTO produits (id, nom, prix, disponible) VALUES
                (1, 'Plat', 8000, 1),
                (2, 'Boisson', 2500, 1),
                (3, 'Indisponible', 1000, 0)"
        );
        $this->db->exec(
            "CREATE TABLE orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                status TEXT NOT NULL DEFAULT 'draft',
                total REAL NOT NULL DEFAULT 0,
                FOREIGN KEY (customer_id) REFERENCES utilisateurs(id)
            )"
        );
        $this->db->exec(
            'CREATE TABLE order_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                product_id INTEGER,
                product_name TEXT NOT NULL,
                quantity INTEGER NOT NULL,
                unit_price REAL NOT NULL,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
            )'
        );
        $this->model = new CommandeModel($this->db);
    }

    public function testCreatesSeveralLinesAndKeepsUnitPricesAsSnapshots(): void
    {
        $commandeId = $this->model->creer(1, [1 => 2, 2 => 3]);
        $detail = self::requireDetail($this->model->trouverDetail($commandeId, 1));

        self::assertSame('draft', $detail['commande']['status']);
        self::assertEquals(23500, $detail['commande']['total']);
        self::assertCount(2, $detail['lignes']);
        self::assertEquals(8000, $detail['lignes'][0]['unit_price']);
        self::assertSame('Plat', $detail['lignes'][0]['product_name']);

        $this->db->exec('UPDATE produits SET prix = 12000 WHERE id = 1');
        $updated = self::requireDetail($this->model->trouverDetail($commandeId));
        self::assertEquals(23500, $updated['commande']['total']);
        self::assertEquals(8000, $updated['lignes'][0]['unit_price']);
    }

    public function testOnlyOwnerCanModifyDraftLinesAndTotalIsRecalculated(): void
    {
        $commandeId = $this->model->creer(1, [1 => 2, 2 => 1]);
        $detail = self::requireDetail($this->model->trouverDetail($commandeId));
        $ligneId = $detail['lignes'][0]['id'];

        self::assertNull($this->model->trouverDetail($commandeId, 2));
        self::assertFalse($this->model->modifierQuantite($commandeId, 2, $ligneId, 5));
        self::assertSame(1, count($this->model->trouverPourClient(1)));
        self::assertSame([], $this->model->trouverPourClient(2));

        self::assertTrue($this->model->modifierQuantite($commandeId, 1, $ligneId, 3));
        $modified = self::requireDetail($this->model->trouverDetail($commandeId, 1));
        self::assertEquals(26500, $modified['commande']['total']);

        self::assertTrue($this->model->supprimerLigne($commandeId, 1, $ligneId));
        $afterDelete = self::requireDetail($this->model->trouverDetail($commandeId, 1));
        self::assertEquals(2500, $afterDelete['commande']['total']);
    }

    public function testUnavailableProductsAreRejectedAndManagerStatusTransitionsAreRestricted(): void
    {
        try {
            $this->model->creer(1, [3 => 1]);
            self::fail('An unavailable product must not be ordered.');
        } catch (\DomainException $exception) {
            self::assertSame('Un produit du panier n’est plus disponible.', $exception->getMessage());
        }

        $commandeId = $this->model->creer(1, [1 => 1]);
        self::assertTrue($this->model->changerStatut($commandeId, 'validated'));
        self::assertFalse($this->model->changerStatut($commandeId, 'draft'));
        self::assertTrue($this->model->changerStatut($commandeId, 'delivered'));
        self::assertFalse($this->model->annulerParGestionnaire($commandeId));

        $autreCommande = $this->model->creer(2, [2 => 1]);
        self::assertTrue($this->model->annulerParGestionnaire($autreCommande));
        $detail = self::requireDetail($this->model->trouverDetail($autreCommande));
        self::assertSame('cancelled', $detail['commande']['status']);
    }

    /**
     * @param array{commande:array{id:int,customer_id:int,customer_name:string,email:string,created_at:string,status:string,total:float},lignes:list<array{id:int,product_id:int|null,product_name:string,quantity:int,unit_price:float,line_total:float}>}|null $detail
     * @return array{commande:array{id:int,customer_id:int,customer_name:string,email:string,created_at:string,status:string,total:float},lignes:list<array{id:int,product_id:int|null,product_name:string,quantity:int,unit_price:float,line_total:float}>}
     */
    private static function requireDetail(?array $detail): array
    {
        if ($detail === null) {
            throw new \RuntimeException('Expected an order detail.');
        }

        return $detail;
    }
}
