<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\UtilisateurModel;
use App\Utils\Config;
use flight\Engine;
use flight\Session;

class AdminController
{
    private Engine $app;
    private Session $session;
    private UtilisateurModel $utilisateurModel;

    public function __construct(Engine $app, Config $config, Session $session)
    {
        $this->app = $app;
        $this->session = $session;
        $this->utilisateurModel = new UtilisateurModel($config);
    }

    public function index(): void
    {
        $utilisateur = $this->autoriserAdmin();
        if ($utilisateur === null) {
            return;
        }

        $this->app->render('admin/index', [
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    public function utilisateurs(): void
    {
        $utilisateur = $this->autoriserAdmin();
        if ($utilisateur === null) {
            return;
        }

        $this->app->render('admin/utilisateurs', [
            'utilisateur' => $utilisateur,
            'utilisateurs' => $this->utilisateurModel->trouverTous(),
            'csrf_token' => $this->csrfToken(),
            'message' => $this->consumeMessage(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function modifierRole($id): void
    {
        $utilisateur = $this->autoriserAdmin();
        if ($utilisateur === null) {
            return;
        }

        $data = $this->app->request()->data->getData();
        $submittedToken = $data['csrf_token'] ?? null;
        $storedToken = $this->session->get('security.csrf_token');
        if (!is_string($submittedToken)
            || !is_string($storedToken)
            || $submittedToken === ''
            || !hash_equals($storedToken, $submittedToken)
        ) {
            $this->app->halt(403, 'Jeton de sécurité invalide');
            return;
        }

        $role = $data['role'] ?? null;
        $userId = (int) $id;
        $roles = ['user', 'commercial', 'gestionnaire', 'admin'];
        if (!is_string($role) || !in_array($role, $roles, true)) {
            $this->session->set('admin.message', 'Le rôle sélectionné est invalide.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        if ($this->utilisateurModel->trouverParId($userId) === null) {
            $this->app->halt(404, 'Utilisateur introuvable');
            return;
        }

        if ((int) ($utilisateur['id'] ?? 0) === $userId
            && ($utilisateur['role'] ?? null) !== $role
        ) {
            $this->session->set('admin.message', 'Vous ne pouvez pas modifier votre propre rôle.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        $this->utilisateurModel->modifierRole($userId, $role);
        $this->session->set('admin.message', 'Le rôle de l’utilisateur a été mis à jour.');
        $this->app->redirect('/admin/utilisateurs');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function autoriserAdmin(): ?array
    {
        $utilisateur = $this->session->get('utilisateur');
        if (!is_array($utilisateur)) {
            $this->app->redirect('/login');
            return null;
        }
        if (($utilisateur['role'] ?? null) !== 'admin') {
            $this->app->halt(403, 'Accès interdit');
            return null;
        }

        return $utilisateur;
    }

    private function csrfToken(): string
    {
        $token = $this->session->get('security.csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set('security.csrf_token', $token);
        }

        return $token;
    }

    private function consumeMessage(): ?string
    {
        $message = $this->session->get('admin.message');
        $this->session->delete('admin.message');

        return is_string($message) ? $message : null;
    }
}
