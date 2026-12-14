<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;
use PDO;
use RuntimeException;

class ProduitModel
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{produits:list<array{id:int,nom:string,description:string|null,prix:float,image:string|null,disponible:int,categorie:string|null}>,total:int,page:int,pages:int}
     */
    public function trouverPage(
        int $page,
        int $parPage = 8,
        bool $disponiblesSeulement = true,
        string $q = '',
        ?int $categorieId = null,
        string $tri = 'categorie',
        string $ordre = 'asc'
    ): array {
        $parPage = max(1, $parPage);
        $conditions = ['p.deleted_at IS NULL'];
        $params = [];

        if ($disponiblesSeulement) {
            $conditions[] = 'p.disponible = 1';
        }
        $q = trim($q);
        if ($q !== '') {
            $conditions[] = '(p.nom LIKE :q1 OR p.description LIKE :q2)';
            $params[':q1'] = '%' . $q . '%';
            $params[':q2'] = '%' . $q . '%';
        }
        if ($categorieId !== null) {
            $conditions[] = 'p.categorie_id = :cat';
            $params[':cat'] = $categorieId;
        }

        $where = ' WHERE ' . implode(' AND ', $conditions);
        $countSql = 'SELECT COUNT(*) FROM produits p LEFT JOIN categories c ON c.id = p.categorie_id' . $where;
        $countStatement = $this->db->prepare($countSql);
        foreach ($params as $name => $value) {
            $countStatement->bindValue($name, $value, $name === ':cat' ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStatement->execute();
        $total = (int) $countStatement->fetchColumn();
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        $tris = [
            'categorie' => ['c.nom', 'p.nom'],
            'nom' => ['p.nom'],
            'prix' => ['p.prix', 'p.nom'],
        ];
        $colonnesTri = $tris[$tri] ?? $tris['categorie'];
        $direction = strtolower($ordre) === 'desc' ? 'DESC' : 'ASC';
        $orderBy = implode(' ' . $direction . ', ', $colonnesTri) . ' ' . $direction . ', p.id ASC';

        $sql = "
            SELECT p.id, p.nom, p.description, p.prix, p.image, p.disponible, p.stock,
                c.nom AS categorie
            FROM produits p
            LEFT JOIN categories c ON c.id = p.categorie_id
            {$where}
            ORDER BY {$orderBy}
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value, $name === ':cat' ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $parPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'produits' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * @return list<array{id:int,nom:string,description:string|null,prix:float,image:string|null,disponible:int,categorie:string|null}>
     */
    public function trouverTous(): array
    {
        $stmt = $this->db->query(
            'SELECT p.id, p.nom, p.description, p.prix, p.image, p.disponible, p.stock,
                    c.nom AS categorie
             FROM produits p
             LEFT JOIN categories c ON c.id = p.categorie_id
             WHERE p.deleted_at IS NULL
             ORDER BY c.nom, p.nom'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les produits.');
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array{id:int,nom:string}>
     */
    public function trouverCategories(): array
    {
        $stmt = $this->db->query('SELECT id, nom FROM categories ORDER BY nom');
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les catégories.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array{id:int,nom:string,description:string|null,prix:float,image:string|null,disponible:int,categorie_id:int|null}|null
     */
    public function trouverParId(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nom, description, prix, image, disponible, stock, categorie_id
             FROM produits WHERE id = :id AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $produit = $stmt->fetch(PDO::FETCH_ASSOC);

        return $produit ?: null;
    }

    /**
     * @return array{id:int,nom:string,description:string|null,prix:float,image:string|null,disponible:int,categorie:string|null}|null
     */
    public function trouverDetailParId(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.nom, p.description, p.prix, p.image, p.disponible, p.stock,
                    c.nom AS categorie
             FROM produits p
             LEFT JOIN categories c ON c.id = p.categorie_id
             WHERE p.id = :id AND p.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $produit = $stmt->fetch(PDO::FETCH_ASSOC);

        return $produit ?: null;
    }

    public function categorieExiste(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM categories WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array{nom:string,description:string,prix:float,categorie_id:int|null,image:string|null,disponible:int,stock:int} $produit
     */
    public function creer(array $produit): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO produits (nom, description, prix, categorie_id, image, disponible, stock)
             VALUES (:nom, :description, :prix, :categorie_id, :image, :disponible, :stock)'
        );
        $stmt->execute([
            ':nom' => $produit['nom'],
            ':description' => $produit['description'] !== '' ? $produit['description'] : null,
            ':prix' => $produit['prix'],
            ':categorie_id' => $produit['categorie_id'],
            ':image' => $produit['image'],
            ':disponible' => $produit['disponible'],
            ':stock' => $produit['stock'],
        ]);
    }

    /**
     * @param array{nom:string,description:string,prix:float,categorie_id:int|null,image:string|null,disponible:int,stock:int} $produit
     */
    public function modifier(int $id, array $produit): void
    {
        $stmt = $this->db->prepare(
            'UPDATE produits
             SET nom = :nom, description = :description, prix = :prix,
                 categorie_id = :categorie_id, image = :image, disponible = :disponible, stock = :stock
             WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $id,
            ':nom' => $produit['nom'],
            ':description' => $produit['description'] !== '' ? $produit['description'] : null,
            ':prix' => $produit['prix'],
            ':categorie_id' => $produit['categorie_id'],
            ':image' => $produit['image'],
            ':disponible' => $produit['disponible'],
            ':stock' => $produit['stock'],
        ]);
    }

    public function changerDisponibilite(int $id, int $disponible): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE produits SET disponible = :disponible WHERE id = :id AND deleted_at IS NULL'
        );

        return $stmt->execute([':id' => $id, ':disponible' => $disponible]);
    }

    public function supprimerLogiquement(int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE produits SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public function restaurer(int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE produits SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL'
        );
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public function supprimerDefinitivement(int $id): bool|string
    {
        $check = $this->db->prepare(
            'SELECT deleted_at FROM produits WHERE id = :id LIMIT 1'
        );
        $check->execute([':id' => $id]);
        $row = $check->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row['deleted_at'] === null) {
            return 'Le produit doit être dans la corbeille avant sa suppression définitive.';
        }

        $reference = $this->db->prepare(
            'SELECT 1 FROM order_lines WHERE product_id = :id LIMIT 1'
        );
        $reference->execute([':id' => $id]);
        if ($reference->fetchColumn() !== false) {
            return 'Suppression impossible : ce produit est référencé par une ou plusieurs ventes.';
        }

        $stmt = $this->db->prepare('DELETE FROM produits WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() === 1;
    }

    /** @return list<array{id:int,nom:string,prix:float,stock:int,image:string|null,deleted_at:string|null}> */
    public function trouverCorbeilleProduits(): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nom, prix, stock, image, deleted_at
             FROM produits WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id DESC'
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
