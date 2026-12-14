<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;
use PDO;
use RuntimeException;
use App\Utils\Periode;
use DateTimeImmutable;
use DateTimeZone;

class CommandeModel
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @param array<int, int> $panier Product ID => quantity
     */
    public function creer(int $clientId, array $panier, ?string $requestKey = null): int
    {
        if ($clientId < 1) {
            throw new \InvalidArgumentException('Le panier est vide ou invalide.');
        }

        if ($requestKey !== null) {
            if (!preg_match('/\A[a-f0-9]{64}\z/', $requestKey)) {
                throw new \InvalidArgumentException('La clé de demande est invalide.');
            }

            $commandeExistante = $this->trouverCommandeParCle($requestKey, $clientId);
            if ($commandeExistante !== null) {
                return $commandeExistante;
            }
        }

        if ($panier === []) {
            throw new \DomainException('Votre panier est vide.');
        }

        $this->db->beginTransaction();
        try {
            $commande = $this->db->prepare(
                "INSERT INTO orders (customer_id, status, total, request_key)
                 VALUES (:customer_id, 'draft', 0, :request_key)"
            );
            $commande->execute([
                ':customer_id' => $clientId,
                ':request_key' => $requestKey,
            ]);
            $commandeId = (int) $this->db->lastInsertId();

            $produitStatement = $this->db->prepare(
                'SELECT id, nom, prix FROM produits
                 WHERE id = :id AND disponible = 1 AND deleted_at IS NULL'
            );
            $ligneStatement = $this->db->prepare(
                'INSERT INTO order_lines (order_id, product_id, product_name, quantity, unit_price)
                 VALUES (:order_id, :product_id, :product_name, :quantity, :unit_price)'
            );

            foreach ($panier as $produitId => $quantite) {
                if ($produitId < 1 || $quantite < 1) {
                    throw new \InvalidArgumentException('Le panier contient une quantité invalide.');
                }

                $produitStatement->execute([':id' => $produitId]);
                $produit = $produitStatement->fetch(PDO::FETCH_ASSOC);
                if (!is_array($produit)) {
                    throw new \DomainException('Un produit du panier n’est plus disponible.');
                }

                $ligneStatement->execute([
                    ':order_id' => $commandeId,
                    ':product_id' => $produitId,
                    ':product_name' => $produit['nom'],
                    ':quantity' => $quantite,
                    ':unit_price' => $produit['prix'],
                ]);
            }

            $this->recalculerTotal($commandeId);
            $this->db->commit();

            return $commandeId;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            if ($requestKey !== null) {
                $commandeExistante = $this->trouverCommandeParCle($requestKey, $clientId);
                if ($commandeExistante !== null) {
                    return $commandeExistante;
                }
            }

            throw $exception;
        }
    }

    private function trouverCommandeParCle(string $requestKey, int $clientId): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT id, customer_id FROM orders WHERE request_key = :request_key'
        );
        $stmt->execute([':request_key' => $requestKey]);
        $commande = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($commande)) {
            return null;
        }
        if ((int) $commande['customer_id'] !== $clientId) {
            throw new \DomainException('La clé de demande a déjà été utilisée.');
        }

        return (int) $commande['id'];
    }

    /**
     * @return list<array{id:int,nom:string,prix:float,image:string|null,quantite:int,sous_total:float}>
     */
    /**
     * @param array<int, int> $panier
     * @return list<array{id:int,nom:string,prix:float,image:string|null,quantite:int,sous_total:float}>
     */
    public function trouverProduitsDuPanier(array $panier): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nom, prix, image FROM produits
             WHERE id = :id AND disponible = 1 AND deleted_at IS NULL'
        );
        $produits = [];
        foreach ($panier as $id => $quantite) {
            if ($id < 1 || $quantite < 1) {
                continue;
            }
            $stmt->execute([':id' => $id]);
            $produit = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($produit)) {
                continue;
            }

            $prix = (float) $produit['prix'];
            $produits[] = [
                'id' => (int) $produit['id'],
                'nom' => (string) $produit['nom'],
                'prix' => $prix,
                'image' => $produit['image'] !== null ? (string) $produit['image'] : null,
                'quantite' => $quantite,
                'sous_total' => $prix * $quantite,
            ];
        }

        return $produits;
    }

    public function produitDisponible(int $id): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM produits WHERE id = :id AND disponible = 1 AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return list<array{id:int,customer_id:int,customer_name:string,email:string,created_at:string,status:string,total:float}>
     */
    public function trouverPourClient(int $clientId): array
    {
        return $this->rechercher($clientId, '', null, null, null, 'id', 'desc');
    }

    /**
     * @return list<array{id:int,customer_id:int,customer_name:string,email:string,created_at:string,status:string,total:float}>
     */
    public function trouverToutes(): array
    {
        return $this->rechercher(null, '', null, null, null, 'id', 'desc');
    }

    /**
     * @return list<array{id:int,customer_id:int,customer_name:string,email:string,created_at:string,status:string,total:float}>
     */
    public function rechercher(
        ?int $clientId,
        string $q,
        ?string $statut,
        ?string $debut,
        ?string $fin,
        string $tri,
        string $ordre,
        ?int $limite = null
    ): array {
        $conditions = ['o.deleted_at IS NULL'];
        $params = [];

        if ($clientId !== null) {
            $conditions[] = 'o.customer_id = :client';
            $params[':client'] = $clientId;
        }
        $q = trim($q);
        if ($q !== '') {
            $conditions[] = '(u.nom LIKE :q1 OR u.email LIKE :q2)';
            $params[':q1'] = '%' . $q . '%';
            $params[':q2'] = '%' . $q . '%';
        }
        if ($statut !== null && in_array($statut, ['draft', 'validated', 'delivered', 'cancelled'], true)) {
            $conditions[] = 'o.status = :statut';
            $params[':statut'] = $statut;
        }
        if ($debut !== null && $fin !== null) {
            $b = Periode::bornes($debut, $fin);
            $conditions[] = 'o.created_at >= :debut AND o.created_at < :fin';
            $params[':debut'] = $b['debut'];
            $params[':fin'] = $b['fin'];
        }

        $where = ' WHERE ' . implode(' AND ', $conditions);
        $tris = [
            'id' => 'o.id',
            'date' => 'o.created_at',
            'statut' => 'o.status',
            'total' => 'o.total',
            'client' => 'u.nom',
        ];
        $colonne = $tris[$tri] ?? 'o.id';
        $direction = strtolower($ordre) === 'asc' ? 'ASC' : 'DESC';

        $sql = 'SELECT o.id, o.customer_id, u.nom AS customer_name, u.email,
                       o.created_at, o.status, o.total
                FROM orders o
                JOIN utilisateurs u ON u.id = o.customer_id
                ' . $where . '
                ORDER BY ' . $colonne . ' ' . $direction . ', o.id DESC'
                . ($limite !== null ? ' LIMIT :limite' : '');

        $stmt = $this->db->prepare($sql);
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value, $name === ':client' ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        if ($limite !== null) {
            $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array{
     *   dujour:int,
     *   brouillons:int,
     *   validees:int,
     *   en_attente:int,
     *   chiffre_affaires:float,
     *   commandes_periode:int,
     *   serie:list<array{jour:string,commandes:int,chiffre_affaires:float}>
     * }
     */
    public function statistiquesTableauBord(
        string $debutUtc,
        string $finUtc,
        string $jourDebutUtc,
        string $jourFinUtc,
        string $debutLocal,
        string $finLocal
    ): array {
        $periodeStatement = $this->db->prepare(
            "SELECT COUNT(*) AS commandes_periode,
                    SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS brouillons,
                    SUM(CASE WHEN status = 'validated' THEN 1 ELSE 0 END) AS validees,
                    SUM(CASE WHEN status = 'delivered' THEN total ELSE 0 END) AS chiffre_affaires
             FROM orders
             WHERE deleted_at IS NULL
               AND created_at >= :debut AND created_at < :fin"
        );
        $periodeStatement->execute([
            ':debut' => $debutUtc,
            ':fin' => $finUtc,
        ]);
        $periode = $periodeStatement->fetch(PDO::FETCH_ASSOC);
        $brouillons = (int) ($periode['brouillons'] ?? 0);
        $validees = (int) ($periode['validees'] ?? 0);

        $jourStatement = $this->db->prepare(
            'SELECT COUNT(*) AS dujour
             FROM orders
             WHERE deleted_at IS NULL
               AND created_at >= :debut AND created_at < :fin'
        );
        $jourStatement->execute([
            ':debut' => $jourDebutUtc,
            ':fin' => $jourFinUtc,
        ]);
        $dujour = (int) $jourStatement->fetchColumn();

        $serieStatement = $this->db->prepare(
            "SELECT date(created_at, '+3 hours') AS jour,
                    COUNT(*) AS commandes,
                    SUM(CASE WHEN status = 'delivered' THEN total ELSE 0 END) AS chiffre_affaires
             FROM orders
             WHERE deleted_at IS NULL
               AND created_at >= :debut AND created_at < :fin
             GROUP BY date(created_at, '+3 hours')
             ORDER BY jour ASC"
        );
        $serieStatement->execute([
            ':debut' => $debutUtc,
            ':fin' => $finUtc,
        ]);

        $valeurs = [];
        foreach ($serieStatement->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
            $valeurs[(string) $ligne['jour']] = [
                'commandes' => (int) $ligne['commandes'],
                'chiffre_affaires' => (float) $ligne['chiffre_affaires'],
            ];
        }

        $serie = [];
        $tz = new DateTimeZone('Indian/Antananarivo');
        $courant = DateTimeImmutable::createFromFormat('!Y-m-d', $debutLocal, $tz);
        $finDate = DateTimeImmutable::createFromFormat('!Y-m-d', $finLocal, $tz);
        if ($courant !== false && $finDate !== false) {
            for ($jour = $courant; $jour <= $finDate; $jour = $jour->modify('+1 day')) {
                $cle = $jour->format('Y-m-d');
                $serie[] = [
                    'jour' => $cle,
                    'commandes' => $valeurs[$cle]['commandes'] ?? 0,
                    'chiffre_affaires' => $valeurs[$cle]['chiffre_affaires'] ?? 0.0,
                ];
            }
        }

        return [
            'dujour' => $dujour,
            'brouillons' => $brouillons,
            'validees' => $validees,
            'en_attente' => $brouillons + $validees,
            'chiffre_affaires' => (float) ($periode['chiffre_affaires'] ?? 0),
            'commandes_periode' => (int) ($periode['commandes_periode'] ?? 0),
            'serie' => $serie,
        ];
    }

    /**
     * @return array{commande:array{id:int,customer_id:int,customer_name:string,email:string,created_at:string,status:string,total:float},lignes:list<array{id:int,product_id:int|null,product_name:string,quantity:int,unit_price:float,line_total:float}>}|null
     */
    public function trouverDetail(int $id, ?int $clientId = null): ?array
    {
        $sql = 'SELECT o.id, o.customer_id, u.nom AS customer_name, u.email,
                       o.created_at, o.status, o.total
                FROM orders o
                JOIN utilisateurs u ON u.id = o.customer_id
                WHERE o.id = :id AND o.deleted_at IS NULL';
        $params = [':id' => $id];
        if ($clientId !== null) {
            $sql .= ' AND o.customer_id = :customer_id';
            $params[':customer_id'] = $clientId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $commande = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($commande)) {
            return null;
        }

        $lignesStatement = $this->db->prepare(
            'SELECT id, product_id, product_name, quantity, unit_price,
                    quantity * unit_price AS line_total
             FROM order_lines WHERE order_id = :order_id ORDER BY id'
        );
        $lignesStatement->execute([':order_id' => $id]);

        $commandeData = [
            'id' => (int) $commande['id'],
            'customer_id' => (int) $commande['customer_id'],
            'customer_name' => (string) $commande['customer_name'],
            'email' => (string) $commande['email'],
            'created_at' => (string) $commande['created_at'],
            'status' => (string) $commande['status'],
            'total' => (float) $commande['total'],
        ];
        $lignes = [];
        foreach ($lignesStatement->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
            $lignes[] = [
                'id' => (int) $ligne['id'],
                'product_id' => $ligne['product_id'] === null ? null : (int) $ligne['product_id'],
                'product_name' => (string) $ligne['product_name'],
                'quantity' => (int) $ligne['quantity'],
                'unit_price' => (float) $ligne['unit_price'],
                'line_total' => (float) $ligne['line_total'],
            ];
        }

        return ['commande' => $commandeData, 'lignes' => $lignes];
    }

    public function modifierQuantite(int $commandeId, int $clientId, int $ligneId, int $quantite): bool
    {
        if ($quantite < 1) {
            return false;
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "UPDATE order_lines SET quantity = :quantity
                 WHERE id = :line_id AND order_id = :order_id
                   AND EXISTS (
                       SELECT 1 FROM orders
                       WHERE orders.id = order_lines.order_id
                         AND customer_id = :customer_id AND status = 'draft'
                   )"
            );
            $stmt->execute([
                ':quantity' => $quantite,
                ':line_id' => $ligneId,
                ':order_id' => $commandeId,
                ':customer_id' => $clientId,
            ]);
            if ($stmt->rowCount() === 0) {
                $this->db->rollBack();
                return false;
            }

            $this->recalculerTotal($commandeId);
            $this->db->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function supprimerLigne(int $commandeId, int $clientId, int $ligneId): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "DELETE FROM order_lines
                 WHERE id = :line_id AND order_id = :order_id
                   AND EXISTS (
                       SELECT 1 FROM orders
                       WHERE orders.id = order_lines.order_id
                         AND customer_id = :customer_id AND status = 'draft'
                   )"
            );
            $stmt->execute([
                ':line_id' => $ligneId,
                ':order_id' => $commandeId,
                ':customer_id' => $clientId,
            ]);
            if ($stmt->rowCount() === 0) {
                $this->db->rollBack();
                return false;
            }

            $this->recalculerTotal($commandeId);
            $this->db->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function annulerBrouillon(int $commandeId, int $clientId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE orders SET status = 'cancelled'
             WHERE id = :id AND customer_id = :customer_id AND status = 'draft'"
        );

        return $stmt->execute([':id' => $commandeId, ':customer_id' => $clientId])
            && $stmt->rowCount() === 1;
    }

    public function changerStatut(int $commandeId, string $statut): bool
    {
        if (!in_array($statut, ['validated', 'delivered'], true)) {
            return false;
        }
        $previous = $statut === 'validated' ? 'draft' : 'validated';
        $stmt = $this->db->prepare(
            'UPDATE orders SET status = :status WHERE id = :id AND status = :previous'
        );

        return $stmt->execute([
            ':id' => $commandeId,
            ':status' => $statut,
            ':previous' => $previous,
        ]) && $stmt->rowCount() === 1;
    }

    public function annulerParGestionnaire(int $commandeId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE orders SET status = 'cancelled'
             WHERE id = :id AND status IN ('draft', 'validated')"
        );

        return $stmt->execute([':id' => $commandeId]) && $stmt->rowCount() === 1;
    }

    public function supprimerLogiquement(int $commandeId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE orders SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status = 'cancelled' AND deleted_at IS NULL"
        );
        $stmt->execute([':id' => $commandeId]);
        return $stmt->rowCount() === 1;
    }

    public function restaurer(int $commandeId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE orders SET deleted_at = NULL
             WHERE id = :id AND deleted_at IS NOT NULL'
        );
        $stmt->execute([':id' => $commandeId]);
        return $stmt->rowCount() === 1;
    }

    public function supprimerDefinitivement(int $commandeId): bool|string
    {
        $check = $this->db->prepare(
            'SELECT deleted_at FROM orders WHERE id = :id LIMIT 1'
        );
        $check->execute([':id' => $commandeId]);
        $row = $check->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row['deleted_at'] === null) {
            return 'La commande doit être dans la corbeille avant sa suppression définitive.';
        }

        $stmt = $this->db->prepare('DELETE FROM orders WHERE id = :id');
        $stmt->execute([':id' => $commandeId]);
        return $stmt->rowCount() === 1;
    }

    /** @return list<array{id:int,customer_id:int,customer_name:string,status:string,total:float,deleted_at:string|null}> */
    public function trouverCorbeilleCommandes(): array
    {
        $stmt = $this->db->prepare(
            'SELECT o.id, o.customer_id, u.nom AS customer_name,
                    o.status, o.total, o.deleted_at
             FROM orders o
             JOIN utilisateurs u ON u.id = o.customer_id
             WHERE o.deleted_at IS NOT NULL
             ORDER BY o.deleted_at DESC, o.id DESC'
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function recalculerTotal(int $commandeId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE orders
             SET total = COALESCE(
                 (SELECT SUM(quantity * unit_price) FROM order_lines WHERE order_id = :order_id),
                 0
             )
             WHERE id = :id'
        );
        $stmt->execute([':order_id' => $commandeId, ':id' => $commandeId]);
    }
}
