<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\UtilisateurModel;
use App\Utils\Config;
use Flight;
use PDOException;
class SecurityController
{
    private UtilisateurModel $utilisateurModel;

    public function __construct(Config $config)
    {
        $this->utilisateurModel = new UtilisateurModel($config);
    }

    /**
     * Formulaire de connexion
     */
    public function loginForm(): void
    {
        Flight::render('security/login');
    }

    public function login_page(): void
{
    Flight::render('security/login');
}

    /**
     * Inscription
     */
    public function inscription(): void
    {
        $nom = trim($_POST['nom'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $motDePasse = $_POST['mot_de_passe'] ?? '';

        if ($nom === '' || strlen($nom) < 2) {
            Flight::json([
                'success' => false,
                'message' => 'Nom invalide.'
            ], 400);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Flight::json([
                'success' => false,
                'message' => 'Email invalide.'
            ], 400);
            return;
        }

        if (strlen($motDePasse) < 8) {
            Flight::json([
                'success' => false,
                'message' => 'Le mot de passe doit contenir au moins 8 caractères.'
            ], 400);
            return;
        }

        try {
            $this->utilisateurModel->inscrire(
                $nom,
                $email,
                $motDePasse
            );

            Flight::json([
                'success' => true,
                'message' => 'Inscription réussie.'
            ], 201);

        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                Flight::json([
                    'success' => false,
                    'message' => 'Cet email est déjà utilisé.'
                ], 409);
                return;
            }

            Flight::json([
                'success' => false,
                'message' => 'Erreur lors de l’inscription.'
            ], 500);
        }
    }

    /**
     * Connexion
     */
    public function login(): void
    {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $motDePasse = $_POST['mot_de_passe'] ?? '';

        if ($email === '' || $motDePasse === '') {
            Flight::json([
                'success' => false,
                'message' => 'Veuillez remplir tous les champs.'
            ], 400);
            return;
        }

        $utilisateur = $this->utilisateurModel->authentifier(
            $email,
            $motDePasse
        );

        if (!$utilisateur) {
            Flight::json([
                'success' => false,
                'message' => 'Email ou mot de passe incorrect.'
            ], 401);
            return;
        }

        session_regenerate_id(true);

        $_SESSION['utilisateur'] = [
            'id' => $utilisateur['id'],
            'nom' => $utilisateur['nom'],
            'email' => $utilisateur['email'],
            'role' => $utilisateur['role']
        ];

        Flight::json([
            'success' => true,
            'message' => 'Connexion réussie.',
            'redirect' => '/dashboard'
        ]);
    }

    /**
     * Déconnexion
     */
    public function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();

        Flight::redirect('/login');
    }

    /**
     * Vérifier la connexion
     */
    public function estConnecte(): bool
    {
        return isset($_SESSION['utilisateur']);
    }

    /**
     * Récupérer l'utilisateur connecté
     */
    public function utilisateurConnecte(): ?array
    {
        return $_SESSION['utilisateur'] ?? null;
    }
}
