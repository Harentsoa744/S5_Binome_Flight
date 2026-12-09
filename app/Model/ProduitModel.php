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
    public function trouverPage(int $page, int $parPage = 8, bool $disponiblesSeulement = true): array
    {
        $condition = $disponiblesSeulement ? ' WHERE disponible = 1' : '';
        $countStatement = $this->db->query('SELECT COUNT(*) FROM produits' . $condition);
        if ($countStatement === false) {
            throw new RuntimeException('Impossible de compter les produits.');
        }
        $total = (int) $countStatement->fetchColumn();
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        $sql = "
            SELECT p.id, p.nom, p.description, p.prix, p.image, p.disponible,
                c.nom AS categorie
            FROM produits p
            LEFT JOIN categories c ON c.id = p.categorie_id
            {$condition}
            ORDER BY c.nom, p.nom
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);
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
            'SELECT p.id, p.nom, p.description, p.prix, p.image, p.disponible,
                    c.nom AS categorie
             FROM produits p
             LEFT JOIN categories c ON c.id = p.categorie_id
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
            'SELECT id, nom, description, prix, image, disponible, categorie_id
             FROM produits WHERE id = :id LIMIT 1'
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
            'SELECT p.id, p.nom, p.description, p.prix, p.image, p.disponible,
                    c.nom AS categorie
             FROM produits p
             LEFT JOIN categories c ON c.id = p.categorie_id
             WHERE p.id = :id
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
     * @param array{nom:string,description:string,prix:float,categorie_id:int|null,image:string|null,disponible:int} $produit
     */
    public function creer(array $produit): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO produits (nom, description, prix, categorie_id, image, disponible)
             VALUES (:nom, :description, :prix, :categorie_id, :image, :disponible)'
        );
        $stmt->execute([
            ':nom' => $produit['nom'],
            ':description' => $produit['description'] !== '' ? $produit['description'] : null,
            ':prix' => $produit['prix'],
            ':categorie_id' => $produit['categorie_id'],
            ':image' => $produit['image'],
            ':disponible' => $produit['disponible'],
        ]);
    }

    /**
     * @param array{nom:string,description:string,prix:float,categorie_id:int|null,image:string|null,disponible:int} $produit
     */
    public function modifier(int $id, array $produit): void
    {
        $stmt = $this->db->prepare(
            'UPDATE produits
             SET nom = :nom, description = :description, prix = :prix,
                 categorie_id = :categorie_id, image = :image, disponible = :disponible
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
        ]);
    }

    public function changerDisponibilite(int $id, int $disponible): bool
    {
        $stmt = $this->db->prepare('UPDATE produits SET disponible = :disponible WHERE id = :id');

        return $stmt->execute([':id' => $id, ':disponible' => $disponible]);
    }
}
