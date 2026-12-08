<?php

namespace App\Model;

use flight\database\SimplePdo;
use PDO;

class ProduitModel
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array{id:int,nom:string,description:string|null,prix:float,image?:string,disponible:int,categorie:string|null}>
     */
    public function trouverTous(): array
    {
        $sql = "
            SELECT
                p.id,
                p.nom,
                p.description,
                p.prix,
                p.disponible,
                c.nom AS categorie
            FROM produits p
            LEFT JOIN categories c
                ON c.id = p.categorie_id
            ORDER BY c.nom, p.nom
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array{id:int,nom:string,description:string|null,prix:float,image?:string,disponible:int,categorie:string|null}>
     */
    public function trouverDisponibles(): array
    {
        $sql = "
            SELECT
                p.id,
                p.nom,
                p.description,
                p.prix,
                p.disponible,
                c.nom AS categorie
            FROM produits p
            LEFT JOIN categories c
                ON c.id = p.categorie_id
            WHERE p.disponible = 1
            ORDER BY c.nom, p.nom
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
