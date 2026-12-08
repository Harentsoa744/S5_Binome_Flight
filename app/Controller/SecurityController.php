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
    private const CSRF_SESSION_KEY = 'security.csrf_token';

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
public function inscriptionForm(): void
    {
        $this->renderInscription();
    }
private function renderInscription(string $error = '', string $nom = '', string $email = ''): void
    {
        Flight::render('security/inscription', [
            'csrf_token' => $this->csrfToken(),
            'error' => $error,
            'nom' => $nom,
            'email' => $email,
        ]);
    }   

    private function csrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION[self::CSRF_SESSION_KEY])) {
        $_SESSION[self::CSRF_SESSION_KEY] = bin2hex(random_bytes(32));
    }

    return $_SESSION[self::CSRF_SESSION_KEY];
}

    /**
     * Inscription
     */
public function inscription(): void
{
    $nom = trim($_POST['nom'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $motDePasse = $_POST['password'] ?? '';
    $confirmation = $_POST['confirmation'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    // Vérification CSRF
    $sessionToken = $_SESSION[self::CSRF_SESSION_KEY] ?? '';

    if (
        !is_string($sessionToken)
        || !is_string($csrf)
        || $sessionToken === ''
        || !hash_equals($sessionToken, $csrf)
    ) {
        Flight::json([
            'erreur' => 'Token CSRF invalide. Rechargez la page.'
        ], 403);
        return;
    }

    // Vérification du nom
    if (strlen($nom) < 2) {
        Flight::json([
            'erreur' => 'Le nom doit contenir au moins 2 caractères.'
        ], 400);
        return;
    }

    // Vérification email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        Flight::json([
            'erreur' => 'Adresse email invalide.'
        ], 400);
        return;
    }

    // Vérification mot de passe
    if (strlen($motDePasse) < 8) {
        Flight::json([
            'erreur' => 'Le mot de passe doit contenir au moins 8 caractères.'
        ], 400);
        return;
    }

    // Vérification confirmation
    if ($motDePasse !== $confirmation) {
        Flight::json([
            'erreur' => 'Les mots de passe ne correspondent pas.'
        ], 400);
        return;
    }

    try {
        // Création du compte
        $this->utilisateurModel->inscrire(
            $nom,
            $email,
            $motDePasse
        );

        // Récupération de l'utilisateur créé
        $utilisateur = $this->utilisateurModel->trouverParEmail($email);

        if (!$utilisateur) {
            Flight::json([
                'erreur' => 'Inscription effectuée, mais impossible de récupérer le compte.'
            ], 500);
            return;
        }

        // Démarrage de la session si nécessaire
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Renouvellement de l'identifiant de session
        session_regenerate_id(true);

        // Enregistrement de l'utilisateur connecté
        $_SESSION['utilisateur'] = [
            'id' => $utilisateur['id'],
            'nom' => $utilisateur['nom'],
            'email' => $utilisateur['email'],
            'role' => $utilisateur['role']
        ];

        // Réponse JSON
        Flight::json([
            'success' => true,
            'message' => 'Inscription réussie !',
            'redirect' => '/home'
        ], 201);

    } catch (PDOException $e) {

        if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            Flight::json([
                'erreur' => 'Cet email est déjà utilisé.'
            ], 409);
            return;
        }

        Flight::json([
            'erreur' => 'Une erreur est survenue lors de l’inscription.'
        ], 500);
    }
}

    /**
     * Connexion
     */
    public function login(): void
{
    $email = strtolower(trim($_POST['email'] ?? ''));
    $motDePasse = $_POST['password'] ?? '';

    if ($email === '' || $motDePasse === '') {
        Flight::json([
            'erreur' => 'Veuillez remplir tous les champs.'
        ], 400);
        return;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        Flight::json([
            'erreur' => 'Adresse email invalide.'
        ], 400);
        return;
    }

    $utilisateur = $this->utilisateurModel->authentifier(
        $email,
        $motDePasse
    );

    if (!$utilisateur) {
        Flight::json([
            'erreur' => 'Email ou mot de passe incorrect, ou compte désactivé.'
        ], 401);
        return;
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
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
        'message' => 'Connexion réussie !',
        'redirect' => '/home'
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
                (string) session_name(),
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
    /**
     * @return array{id:int,nom:string,email:string,role:string}|null
     */
    public function utilisateurConnecte(): ?array
    {
        return $_SESSION['utilisateur'] ?? null;
    }
}
