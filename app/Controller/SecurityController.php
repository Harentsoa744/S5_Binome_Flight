<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\UtilisateurModel;
use App\Utils\Config;
use flight\Engine;
use flight\Session;
use PDOException;

class SecurityController
{
    private Engine $app;
    private Session $session;
    private UtilisateurModel $utilisateurModel;

    private const CSRF_SESSION_KEY = 'security.csrf_token';
    private const FLASH_SESSION_KEY = 'security.flash';

    public function __construct(Engine $app, Config $config, Session $session)
    {
        $this->app = $app;
        $this->session = $session;
        $this->utilisateurModel = new UtilisateurModel($config);
    }

    public function loginForm(): void
    {
        if ($this->estConnecte()) {
            $this->app->redirect('/produits');
            return;
        }

        $flash = $this->consumeFlash();
        $this->app->render('security/login', [
            'csrf_token' => $this->csrfToken(),
            'flash' => $flash,
            'email' => $flash['email'] ?? '',
            'utilisateur' => null,
        ]);
    }

    public function inscriptionForm(): void
    {
        if ($this->estConnecte()) {
            $this->app->redirect('/produits');
            return;
        }

        $flash = $this->consumeFlash();
        $this->app->render('security/inscription', [
            'csrf_token' => $this->csrfToken(),
            'flash' => $flash,
            'nom' => $flash['nom'] ?? '',
            'email' => $flash['email'] ?? '',
            'utilisateur' => null,
        ]);
    }

    public function inscription(): void
    {
        $nom = trim($this->postString('nom'));
        $email = strtolower(trim($this->postString('email')));
        $motDePasse = $this->postString('password');
        $confirmation = $this->postString('confirmation');

        if (!$this->hasValidCsrfToken()) {
            $this->flashAndRedirect('/inscription', 'Jeton de sécurité invalide. Rechargez la page.');
            return;
        }

        if (strlen($nom) < 2) {
            $this->flashAndRedirect('/inscription', 'Le nom doit contenir au moins 2 caractères.', 'danger', $nom, $email);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flashAndRedirect('/inscription', 'Adresse email invalide.', 'danger', $nom, $email);
            return;
        }

        if (strlen($motDePasse) < 8) {
            $this->flashAndRedirect('/inscription', 'Le mot de passe doit contenir au moins 8 caractères.', 'danger', $nom, $email);
            return;
        }

        if ($motDePasse !== $confirmation) {
            $this->flashAndRedirect('/inscription', 'Les mots de passe ne correspondent pas.', 'danger', $nom, $email);
            return;
        }

        try {
            if (!$this->utilisateurModel->inscrire($nom, $email, $motDePasse)) {
                $this->flashAndRedirect('/inscription', 'La création du compte a échoué.', 'danger', $nom, $email);
                return;
            }

            $utilisateur = $this->utilisateurModel->trouverParEmail($email);
            if ($utilisateur === null) {
                $this->flashAndRedirect('/inscription', 'Compte créé, mais impossible de récupérer ses informations.', 'danger', $nom, $email);
                return;
            }

            $this->ouvrirSessionUtilisateur($utilisateur);
            $this->app->redirect('/produits');
        } catch (PDOException $exception) {
            if (strpos($exception->getMessage(), 'UNIQUE constraint failed') !== false
                || $exception->getCode() === '23000'
            ) {
                $this->flashAndRedirect('/inscription', 'Cette adresse email est déjà utilisée.', 'danger', $nom, $email);
                return;
            }

            $this->flashAndRedirect('/inscription', 'Une erreur est survenue lors de la création du compte.', 'danger', $nom, $email);
        }
    }

    public function login(): void
    {
        $email = strtolower(trim($this->postString('email')));
        $motDePasse = $this->postString('password');

        if (!$this->hasValidCsrfToken()) {
            $this->flashAndRedirect('/login', 'Jeton de sécurité invalide. Rechargez la page.');
            return;
        }

        if ($email === '' || $motDePasse === '') {
            $this->flashAndRedirect('/login', 'Veuillez remplir tous les champs.', 'danger', '', $email);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flashAndRedirect('/login', 'Adresse email invalide.', 'danger', '', $email);
            return;
        }

        try {
            $utilisateur = $this->utilisateurModel->authentifier($email, $motDePasse);
        } catch (PDOException) {
            $this->flashAndRedirect('/login', 'Une erreur est survenue pendant la connexion.', 'danger', '', $email);
            return;
        }

        if ($utilisateur === null) {
            $this->flashAndRedirect('/login', 'Email ou mot de passe incorrect.', 'danger', '', $email);
            return;
        }

        $this->ouvrirSessionUtilisateur($utilisateur);
        $this->app->redirect('/produits');
    }

    public function logout(): void
    {
        if (!$this->hasValidCsrfToken()) {
            $destination = $this->estConnecte() ? '/produits' : '/login';
            $this->flashAndRedirect($destination, 'Jeton de sécurité invalide. Rechargez la page.');
            return;
        }

        $this->session->clear();
        $this->session->regenerate(true);
        $this->setFlash('Vous êtes déconnecté.', 'success');
        $this->app->redirect('/login');
    }

    /**
     * @return array{id:int,nom:string,email:string,role:string}|null
     */
    public function utilisateurConnecte(): ?array
    {
        $utilisateur = $this->session->get('utilisateur');
        if (!is_array($utilisateur)
            || !isset($utilisateur['id'], $utilisateur['nom'], $utilisateur['email'], $utilisateur['role'])
        ) {
            return null;
        }

        return [
            'id' => (int) $utilisateur['id'],
            'nom' => (string) $utilisateur['nom'],
            'email' => (string) $utilisateur['email'],
            'role' => (string) $utilisateur['role'],
        ];
    }

    public function estConnecte(): bool
    {
        return $this->utilisateurConnecte() !== null;
    }

    private function csrfToken(): string
    {
        $token = $this->session->get(self::CSRF_SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::CSRF_SESSION_KEY, $token);
        }

        return $token;
    }

    private function hasValidCsrfToken(): bool
    {
        $submittedToken = $this->postString('csrf_token');
        $sessionToken = $this->session->get(self::CSRF_SESSION_KEY);

        return is_string($sessionToken)
            && $sessionToken !== ''
            && $submittedToken !== ''
            && hash_equals($sessionToken, $submittedToken);
    }

    private function postString(string $key): string
    {
        $value = $this->app->request()->data->getData()[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * @param array{id:int,nom:string,email:string,role:string,date_creation:string} $utilisateur
     */
    private function ouvrirSessionUtilisateur(array $utilisateur): void
    {
        $this->session->regenerate(true);
        $this->session->set('utilisateur', [
            'id' => $utilisateur['id'],
            'nom' => $utilisateur['nom'],
            'email' => $utilisateur['email'],
            'role' => $utilisateur['role'],
        ]);
    }

    private function flashAndRedirect(
        string $path,
        string $message,
        string $type = 'danger',
        string $nom = '',
        string $email = ''
    ): void {
        $this->setFlash($message, $type, $nom, $email);
        $this->app->redirect($path);
    }

    private function setFlash(string $message, string $type, string $nom = '', string $email = ''): void
    {
        $this->session->set(self::FLASH_SESSION_KEY, [
            'message' => $message,
            'type' => $type,
            'nom' => $nom,
            'email' => $email,
        ]);
    }

    /**
     * @return array{message:string,type:string,nom:string,email:string}|null
     */
    private function consumeFlash(): ?array
    {
        $flash = $this->session->get(self::FLASH_SESSION_KEY);
        $this->session->delete(self::FLASH_SESSION_KEY);

        if (!is_array($flash) || !isset($flash['message']) || !is_string($flash['message'])) {
            return null;
        }

        return [
            'message' => $flash['message'],
            'type' => isset($flash['type']) && $flash['type'] === 'success' ? 'success' : 'danger',
            'nom' => isset($flash['nom']) && is_string($flash['nom']) ? $flash['nom'] : '',
            'email' => isset($flash['email']) && is_string($flash['email']) ? $flash['email'] : '',
        ];
    }
}
