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
                disponible INTEGER NOT NULL,
                stock INTEGER NOT NULL DEFAULT 0,
                deleted_at TEXT NULL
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
                request_key TEXT NULL UNIQUE,
                deleted_at TEXT NULL,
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
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES produits(id) ON DELETE SET NULL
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

    public function testRepeatingTheSameRequestKeyReturnsTheExistingOrder(): void
    {
        $requestKey = str_repeat('a', 64);

        $firstId = $this->model->creer(1, [1 => 2], $requestKey);
        $retryId = $this->model->creer(1, [], $requestKey);

        self::assertSame($firstId, $retryId);
        self::assertCount(1, $this->model->trouverPourClient(1));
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

    public function testRechercheFiltresIsolationEtTri(): void
    {
        $this->db->exec("INSERT INTO orders (id, customer_id, created_at, status, total) VALUES
            (10, 1, '2026-12-01 10:00:00', 'validated', 9000),
            (11, 1, '2026-12-02 12:00:00', 'delivered', 15000),
            (12, 2, '2026-12-03 09:00:00', 'cancelled', 3000),
            (13, 2, '2026-12-04 18:00:00', 'draft', 12000)");

        $statut = $this->model->rechercher(null, '', 'validated', null, null, 'id', 'desc');
        self::assertCount(1, $statut);
        self::assertSame(10, (int) $statut[0]['id']);
        $invalide = $this->model->rechercher(null, '', 'invalide', null, null, 'id', 'desc');
        self::assertCount(4, $invalide);

        $periode = $this->model->rechercher(null, '', null, '2026-12-02', '2026-12-03', 'id', 'desc');
        self::assertSame([12, 11], array_map(static fn(array $row): int => (int) $row['id'], $periode));

        $client = $this->model->rechercher(null, 'Client 2', null, null, null, 'id', 'desc');
        self::assertCount(2, $client);

        $isolement = $this->model->rechercher(1, 'Client 2', null, null, null, 'id', 'desc');
        self::assertCount(0, $isolement);

        $triTotal = $this->model->rechercher(null, '', null, null, null, 'total', 'desc');
        self::assertSame(11, (int) $triTotal[0]['id']);
    }

    public function testRechercheAppliqueUneLimite(): void
    {
        $this->db->exec("INSERT INTO orders (id, customer_id, created_at, status, total) VALUES
            (10, 1, '2026-12-01 10:00:00', 'validated', 9000),
            (11, 1, '2026-12-02 12:00:00', 'delivered', 15000),
            (12, 2, '2026-12-03 09:00:00', 'cancelled', 3000),
            (13, 2, '2026-12-04 18:00:00', 'draft', 12000)");

        $commandes = $this->model->rechercher(null, '', null, null, null, 'id', 'desc', 2);

        self::assertCount(2, $commandes);
        self::assertSame([13, 12], array_map(static fn(array $row): int => (int) $row['id'], $commandes));
    }

    public function testTableauBordCalculeJourPeriodeAttenteEtChiffreAffaires(): void
    {
        $this->db->exec("INSERT INTO orders (id, customer_id, created_at, status, total) VALUES
            (20, 1, '2026-12-09 12:00:00', 'draft', 5000),
            (21, 1, '2026-12-09 14:00:00', 'validated', 7000),
            (22, 2, '2026-12-09 15:00:00', 'delivered', 9000),
            (23, 2, '2026-12-08 15:00:00', 'delivered', 3000),
            (24, 2, '2026-12-10 15:00:00', 'cancelled', 10000)");

        $stats = $this->model->statistiquesTableauBord(
            '2026-12-08 21:00:00',
            '2026-12-10 21:00:00',
            '2026-12-08 21:00:00',
            '2026-12-09 21:00:00',
            '2026-12-09',
            '2026-12-10'
        );

        self::assertSame(3, $stats['dujour']);
        self::assertSame(1, $stats['brouillons']);
        self::assertSame(1, $stats['validees']);
        self::assertSame(2, $stats['en_attente']);
        self::assertSame(9000.0, $stats['chiffre_affaires']);
        self::assertSame(4, $stats['commandes_periode']);
        self::assertCount(2, $stats['serie']);
    }

    public function testFiltreDateUtiliseLaJourneeLocale(): void
    {
        $this->db->exec("INSERT INTO orders (id, customer_id, created_at, status, total) VALUES
            (30, 1, '2026-12-08 20:59:59', 'delivered', 1000),
            (31, 1, '2026-12-08 21:00:00', 'delivered', 2000),
            (32, 1, '2026-12-09 20:59:59', 'delivered', 4000),
            (33, 1, '2026-12-09 21:00:00', 'delivered', 8000)");

        $commandes = $this->model->rechercher(null, '', null, '2026-12-09', '2026-12-09', 'id', 'asc');
        self::assertSame([31, 32], array_map(static fn(array $row): int => (int) $row['id'], $commandes));

        $stats = $this->model->statistiquesTableauBord(
            '2026-12-08 21:00:00',
            '2026-12-09 21:00:00',
            '2026-12-08 21:00:00',
            '2026-12-09 21:00:00',
            '2026-12-09',
            '2026-12-09'
        );

        self::assertSame(2, $stats['dujour']);
        self::assertSame(6000.0, $stats['chiffre_affaires']);
    }

    public function testLogicalAndDefinitiveOrderDeletionRules(): void
    {
        $draftId = $this->model->creer(1, [1 => 1]);
        self::assertFalse($this->model->supprimerLogiquement($draftId));
        self::assertNotNull($this->model->trouverDetail($draftId));

        $cancelledId = $this->model->creer(2, [2 => 1]);
        self::assertTrue($this->model->annulerParGestionnaire($cancelledId));
        self::assertTrue($this->model->supprimerLogiquement($cancelledId));
        self::assertNull($this->model->trouverDetail($cancelledId));

        $result = $this->model->supprimerDefinitivement($cancelledId);
        self::assertTrue($result);
        self::assertNull($this->model->trouverDetail($cancelledId));
        $lignes = $this->db->prepare('SELECT * FROM order_lines WHERE order_id = :order_id');
        $lignes->execute([':order_id' => $cancelledId]);
        self::assertSame([], $lignes->fetchAll());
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
