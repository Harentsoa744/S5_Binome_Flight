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
    use AfficheErreurs;
    private Engine $app;
    private Session $session;
    private UtilisateurModel $utilisateurModel;

    private const CSRF_SESSION_KEY = 'security.csrf_token';
    private const FLASH_SESSION_KEY = 'security.flash';
    private const PROFILE_FLASH_SESSION_KEY = 'security.profile_flash';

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
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.', 'erreurs' => ['csrf_token' => 'Jeton CSRF invalide.']], 403);
                return;
            }
            $this->flashAndRedirect('/inscription', 'Jeton de sécurité invalide. Rechargez la page.');
            return;
        }

        if (strlen($nom) < 2) {
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Le nom doit contenir au moins 2 caractères.', 'erreurs' => ['nom' => 'Le nom doit contenir au moins 2 caractères.']], 422);
                return;
            }
            $this->flashAndRedirect('/inscription', 'Le nom doit contenir au moins 2 caractères.', 'danger', $nom, $email);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Adresse email invalide.', 'erreurs' => ['email' => 'Adresse email invalide.']], 422);
                return;
            }
            $this->flashAndRedirect('/inscription', 'Adresse email invalide.', 'danger', $nom, $email);
            return;
        }

        if (strlen($motDePasse) < 8) {
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Le mot de passe doit contenir au moins 8 caractères.', 'erreurs' => ['password' => 'Le mot de passe doit contenir au moins 8 caractères.']], 422);
                return;
            }
            $this->flashAndRedirect('/inscription', 'Le mot de passe doit contenir au moins 8 caractères.', 'danger', $nom, $email);
            return;
        }

        if ($motDePasse !== $confirmation) {
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Les mots de passe ne correspondent pas.', 'erreurs' => ['confirmation' => 'Les mots de passe ne correspondent pas.']], 422);
                return;
            }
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
            $this->session->set('ui.flash', ['message' => 'Votre compte a été créé.', 'type' => 'success']);
            if ($this->estAjax()) {
                $this->app->json(['message' => 'Votre compte a été créé.', 'erreurs' => [], 'redirect' => '/produits'], 200);
                return;
            }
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
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.', 'erreurs' => ['csrf_token' => 'Jeton CSRF invalide.']], 403);
                return;
            }
            $this->flashAndRedirect('/login', 'Jeton de sécurité invalide. Rechargez la page.');
            return;
        }

        if ($email === '' || $motDePasse === '') {
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Veuillez remplir tous les champs.', 'erreurs' => [
                    'email' => $email === '' ? 'Saisissez votre adresse email.' : '',
                    'password' => $motDePasse === '' ? 'Saisissez votre mot de passe.' : '',
                ]], 422);
                return;
            }
            $this->flashAndRedirect('/login', 'Veuillez remplir tous les champs.', 'danger', '', $email);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($this->estAjax()) {
                $this->app->json(['erreur' => 'Adresse email invalide.', 'erreurs' => ['email' => 'Adresse email invalide.']], 422);
                return;
            }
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
        $this->session->set('ui.flash', ['message' => 'Connexion réussie.', 'type' => 'success']);
        if ($this->estAjax()) {
            $this->app->json(['message' => 'Connexion réussie.', 'erreurs' => [], 'redirect' => '/produits'], 200);
            return;
        }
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

    public function profil(): void
    {
        $utilisateur = $this->utilisateurConnecte();
        if ($utilisateur === null) {
            $this->app->redirect('/login');
            return;
        }

        $this->rendreProfil(
            $utilisateur,
            ['nom' => $utilisateur['nom'], 'email' => $utilisateur['email']],
            [],
            [],
            $this->consumeProfileFlash()
        );
    }

    public function modifierProfil(): void
    {
        $utilisateur = $this->utilisateurConnecte();
        if ($utilisateur === null) {
            $this->app->redirect('/login');
            return;
        }

        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken()) {
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return;
        }
        if (array_key_exists('role', $input)) {
            $this->erreur(400, 'Le champ rôle n’est pas modifiable depuis le profil.');
            return;
        }

        $nom = isset($input['nom']) && is_string($input['nom']) ? trim($input['nom']) : '';
        $email = isset($input['email']) && is_string($input['email'])
            ? strtolower(trim($input['email']))
            : '';
        $erreurs = [];
        if (strlen($nom) < 2 || strlen($nom) > 160) {
            $erreurs['nom'] = 'Le nom doit contenir entre 2 et 160 caractères.';
        }
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs['email'] = 'Saisissez une adresse e-mail valide.';
        }
        if ($erreurs !== []) {
            $this->app->response()->status(422);
            $this->rendreProfil(
                $utilisateur,
                ['nom' => $nom, 'email' => $email],
                $erreurs,
                []
            );
            return;
        }

        try {
            if (!$this->utilisateurModel->modifierProfil($utilisateur['id'], $nom, $email)) {
                $this->erreur(500, 'Une erreur est survenue.');
                return;
            }
        } catch (PDOException $exception) {
            if (!$this->estConflitEmail($exception)) {
                throw $exception;
            }

            $this->app->response()->status(422);
            $this->rendreProfil(
                $utilisateur,
                ['nom' => $nom, 'email' => $email],
                ['email' => 'Cette adresse e-mail est déjà utilisée.'],
                []
            );
            return;
        }

        $utilisateur['nom'] = $nom;
        $utilisateur['email'] = $email;
        $this->session->set('utilisateur', $utilisateur);
        $this->setProfileFlash('Profil mis à jour.', 'success');
        $this->app->redirect('/profil');
    }

    public function modifierMotDePasse(): void
    {
        $utilisateur = $this->utilisateurConnecte();
        if ($utilisateur === null) {
            $this->app->redirect('/login');
            return;
        }

        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken()) {
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return;
        }
        if (array_key_exists('role', $input)) {
            $this->erreur(400, 'Le champ rôle n’est pas modifiable depuis le profil.');
            return;
        }

        $ancien = isset($input['ancien_mot_de_passe']) && is_string($input['ancien_mot_de_passe'])
            ? $input['ancien_mot_de_passe']
            : '';
        $nouveau = isset($input['nouveau_mot_de_passe']) && is_string($input['nouveau_mot_de_passe'])
            ? $input['nouveau_mot_de_passe']
            : '';
        $confirmation = isset($input['confirmation_mot_de_passe'])
            && is_string($input['confirmation_mot_de_passe'])
            ? $input['confirmation_mot_de_passe']
            : '';

        $erreursMotDePasse = [];
        if ($ancien === '') {
            $erreursMotDePasse['ancien_mot_de_passe'] = 'Saisissez votre mot de passe actuel.';
        }
        if (strlen($nouveau) < 8) {
            $erreursMotDePasse['nouveau_mot_de_passe'] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        }
        if ($nouveau !== $confirmation) {
            $erreursMotDePasse['confirmation_mot_de_passe'] = 'Les mots de passe ne correspondent pas.';
        }

        if ($erreursMotDePasse === []
            && !$this->utilisateurModel->changerMotDePasse($utilisateur['id'], $ancien, $nouveau)
        ) {
            $erreursMotDePasse['ancien_mot_de_passe'] = 'Le mot de passe actuel est incorrect.';
        }

        if ($erreursMotDePasse !== []) {
            $this->app->response()->status(422);
            $this->rendreProfil(
                $utilisateur,
                ['nom' => $utilisateur['nom'], 'email' => $utilisateur['email']],
                [],
                $erreursMotDePasse
            );
            return;
        }

        $this->setProfileFlash('Mot de passe modifié.', 'success');
        $this->app->redirect('/profil');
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

    private function estAjax(): bool
    {
        return strcasecmp(
            \flight\net\Request::getHeader('X-Requested-With'),
            'XMLHttpRequest'
        ) === 0;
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
    /**
     * @param array{id:int,nom:string,email:string,role:string} $utilisateur
     * @param array{nom:string,email:string} $form
     * @param array<string,string> $erreursProfil
     * @param array<string,string> $erreursMotDePasse
     * @param array{message:string,type:string}|null $flash
     */
    private function rendreProfil(
        array $utilisateur,
        array $form,
        array $erreursProfil,
        array $erreursMotDePasse,
        ?array $flash = null
    ): void {
        $this->app->render('security/profil', [
            'utilisateur' => $utilisateur,
            'form' => $form,
            'erreurs_profil' => $erreursProfil,
            'erreurs_mot_de_passe' => $erreursMotDePasse,
            'flash' => $flash,
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    private function estConflitEmail(PDOException $exception): bool
    {
        return strpos($exception->getMessage(), 'UNIQUE constraint failed') !== false
            || strpos($exception->getMessage(), 'Duplicate entry') !== false
            || in_array((string) $exception->getCode(), ['23000', '23505'], true);
    }

    private function setProfileFlash(string $message, string $type): void
    {
        $this->session->set(self::PROFILE_FLASH_SESSION_KEY, [
            'message' => $message,
            'type' => $type,
        ]);
    }

    /**
     * @return array{message:string,type:string}|null
     */
    private function consumeProfileFlash(): ?array
    {
        $flash = $this->session->get(self::PROFILE_FLASH_SESSION_KEY);
        $this->session->delete(self::PROFILE_FLASH_SESSION_KEY);
        if (!is_array($flash) || !isset($flash['message']) || !is_string($flash['message'])) {
            return null;
        }

        return [
            'message' => $flash['message'],
            'type' => isset($flash['type']) && $flash['type'] === 'success' ? 'success' : 'danger',
        ];
    }
}
