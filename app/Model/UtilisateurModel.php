<?php

declare(strict_types=1);

namespace App\Model;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use PDO;
use RuntimeException;

class UtilisateurModel
{
    private PDO $db;

    public function __construct(Config $config)
    {
        $this->db = DatabaseFactory::create($config);
    }

    /**
     * Inscription d'un utilisateur
     */
    public function inscrire(
        string $nom,
        string $email,
        string $motDePasse
    ): bool {

        $hash = password_hash(
            $motDePasse,
            PASSWORD_DEFAULT
        );

        $sql = "INSERT INTO utilisateurs
                (nom, email, mot_de_passe)
                VALUES (:nom, :email, :password)";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':nom' => trim($nom),
            ':email' => strtolower(trim($email)),
            ':password' => $hash
        ]);
    }

    /**
     * Recherche un utilisateur par email
     */
    /**
     * @return array{id:int,nom:string,email:string,mot_de_passe:string,role:string,date_creation:string}|null
     */
    public function trouverParEmail(string $email): ?array
    {
        $sql = "SELECT *
                FROM utilisateurs
                WHERE email = :email
                LIMIT 1";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':email' => strtolower(trim($email))
        ]);

        $utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

        return $utilisateur ?: null;
    }

    /**
     * Vérification des identifiants
     */
    /**
     * @return array{id:int,nom:string,email:string,role:string,date_creation:string}|null
     */
    public function authentifier(
        string $email,
        string $motDePasse
    ): ?array {

        $utilisateur = $this->trouverParEmail($email);

        if (!$utilisateur) {
            return null;
        }

        if (!password_verify(
            $motDePasse,
            $utilisateur['mot_de_passe']
        )) {
            return null;
        }

        // Retirer le hash avant de retourner les données
        unset($utilisateur['mot_de_passe']);

        return $utilisateur;
    }

    /**
     * Recherche par ID
     */
    /**
     * @return array{id:int,nom:string,email:string,role:string,date_creation:string}|null
     */
    public function trouverParId(int $id): ?array
    {
        $sql = "SELECT id, nom, email, role, date_creation
                FROM utilisateurs
                WHERE id = :id
                LIMIT 1";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([':id' => $id]);

        $utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

        return $utilisateur ?: null;
    }

    /**
     * Vérifier si l'email existe déjà
     */
    public function emailExiste(string $email): bool
    {
        return $this->trouverParEmail($email) !== null;
    }

    /**
     * @return list<array{id:int,nom:string,email:string,role:string,date_creation:string}>
     */
    public function trouverTous(): array
    {
        $stmt = $this->db->query(
            'SELECT id, nom, email, role, date_creation FROM utilisateurs ORDER BY nom, email'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les utilisateurs.');
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function modifierRole(int $id, string $role): bool
    {
        $stmt = $this->db->prepare('UPDATE utilisateurs SET role = :role WHERE id = :id');

        return $stmt->execute([':id' => $id, ':role' => $role]);
    }
    public function modifierProfil(int $id, string $nom, string $email): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE utilisateurs SET nom = :nom, email = :email WHERE id = :id'
        );

        if (!$stmt->execute([
            ':id' => $id,
            ':nom' => trim($nom),
            ':email' => strtolower(trim($email)),
        ])) {
            return false;
        }

        return $stmt->rowCount() > 0 || $this->trouverParId($id) !== null;
    }

    public function changerMotDePasse(int $id, string $ancien, string $nouveau): bool
    {
        $lecture = $this->db->prepare(
            'SELECT mot_de_passe FROM utilisateurs WHERE id = :id'
        );
        $lecture->execute([':id' => $id]);
        $hashActuel = $lecture->fetchColumn();

        if (!is_string($hashActuel) || !password_verify($ancien, $hashActuel)) {
            return false;
        }

        $nouveauHash = password_hash($nouveau, PASSWORD_DEFAULT);
        $miseAJour = $this->db->prepare(
            'UPDATE utilisateurs
             SET mot_de_passe = :nouveau
             WHERE id = :id AND mot_de_passe = :ancien'
        );

        return $miseAJour->execute([
            ':id' => $id,
            ':nouveau' => $nouveauHash,
            ':ancien' => $hashActuel,
        ]) && $miseAJour->rowCount() === 1;
    }
}
