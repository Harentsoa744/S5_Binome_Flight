<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\UtilisateurModel;
use App\Model\ProduitModel;
use App\Model\CommandeModel;
use App\Utils\Config;
use flight\Engine;
use flight\Session;
use flight\database\SimplePdo;

class AdminController
{
    use AfficheErreurs;
    private Engine $app;
    private Session $session;
    private UtilisateurModel $utilisateurModel;
    private ProduitModel $produitModel;
    private CommandeModel $commandeModel;

    public function __construct(Engine $app, Config $config, Session $session, SimplePdo $db)
    {
        $this->app = $app;
        $this->session = $session;
        $this->utilisateurModel = new UtilisateurModel($config);
        $this->produitModel = new ProduitModel($db);
        $this->commandeModel = new CommandeModel($db);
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
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return;
        }

        $role = $data['role'] ?? null;
        $userId = (int) $id;
        $roles = ['user', 'commercial', 'gestionnaire', 'admin'];
        if (!is_string($role) || !in_array($role, $roles, true)) {
            $this->session->set('ui.flash', ['message' => 'Le rôle sélectionné est invalide.', 'type' => 'danger']);
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        if ($this->utilisateurModel->trouverParId($userId) === null) {
            $this->erreur(404, 'Utilisateur introuvable');
            return;
        }

        if ((int) ($utilisateur['id'] ?? 0) === $userId
            && ($utilisateur['role'] ?? null) !== $role
        ) {
            $this->session->set('ui.flash', [
                'message' => 'Vous ne pouvez pas modifier votre propre rôle.',
                'type' => 'danger',
            ]);
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        $this->utilisateurModel->modifierRole($userId, $role);
        $this->session->set('ui.flash', [
            'message' => 'Le rôle de l’utilisateur a été mis à jour.',
            'type' => 'success',
        ]);
        $this->app->redirect('/admin/utilisateurs');
    }

    public function corbeille(): void
    {
        $utilisateur = $this->autoriserAdmin();
        if ($utilisateur === null) {
            return;
        }

        $this->app->render('admin/corbeille', [
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
            'produits' => $this->produitModel->trouverCorbeilleProduits(),
            'commandes' => $this->commandeModel->trouverCorbeilleCommandes(),
        ]);
    }

    /** @param string|int $id */
    public function restaurerProduit($id): void
    {
        if ($this->autoriserActionCorbeille() === null) {
            return;
        }
        $this->produitModel->restaurer((int) $id);
        $this->session->set('ui.flash', ['message' => 'Le produit a été restauré.', 'type' => 'success']);
        $this->app->redirect('/admin/corbeille');
    }

    /** @param string|int $id */
    public function supprimerProduitDefinitivement($id): void
    {
        if ($this->autoriserActionCorbeille() === null) {
            return;
        }
        $resultat = $this->produitModel->supprimerDefinitivement((int) $id);
        $this->session->set('ui.flash', [
            'message' => is_string($resultat)
                ? $resultat
                : 'Le produit a été supprimé définitivement.',
            'type' => is_string($resultat) ? 'danger' : 'success',
        ]);
        $this->app->redirect('/admin/corbeille');
    }

    /** @param string|int $id */
    public function restaurerCommande($id): void
    {
        if ($this->autoriserActionCorbeille() === null) {
            return;
        }
        $this->commandeModel->restaurer((int) $id);
        $this->session->set('ui.flash', ['message' => 'La commande a été restaurée.', 'type' => 'success']);
        $this->app->redirect('/admin/corbeille');
    }

    /** @param string|int $id */
    public function supprimerCommandeDefinitivement($id): void
    {
        if ($this->autoriserActionCorbeille() === null) {
            return;
        }
        $resultat = $this->commandeModel->supprimerDefinitivement((int) $id);
        $this->session->set('ui.flash', [
            'message' => is_string($resultat)
                ? $resultat
                : 'La commande et ses lignes ont été supprimées définitivement.',
            'type' => is_string($resultat) ? 'danger' : 'success',
        ]);
        $this->app->redirect('/admin/corbeille');
    }

    /** @return array<string,mixed>|null */
    private function autoriserActionCorbeille(): ?array
    {
        $utilisateur = $this->autoriserAdmin();
        if ($utilisateur === null) {
            return null;
        }
        $data = $this->app->request()->data->getData();
        $submitted = $data['csrf_token'] ?? null;
        $stored = $this->session->get('security.csrf_token');
        if (!is_string($submitted) || !is_string($stored)
            || $submitted === '' || !hash_equals($stored, $submitted)
        ) {
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return null;
        }
        return $utilisateur;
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
            $this->erreur(403, 'Vous n’avez pas les droits pour accéder à cette page.');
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

}
