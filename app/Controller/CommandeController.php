<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\CommandeModel;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use App\Utils\Periode;

class CommandeController
{
    private Engine $app;
    private CommandeModel $commandeModel;
    private Session $session;

    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->commandeModel = new CommandeModel($db);
        $this->session = $session;
    }

    public function panier(): void
    {
        if ($this->autoriserClient() === null) {
            return;
        }

        $panier = $this->panierSession();
        $produits = $this->commandeModel->trouverProduitsDuPanier($panier);
        $total = array_sum(array_column($produits, 'sous_total'));
        $this->app->render('commandes/panier', [
            'produits' => $produits,
            'total' => $total,
            'csrf_token' => $this->csrfToken(),
            'utilisateur' => $this->session->get('utilisateur'),
            'message' => $this->consumeMessage(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function ajouterAuPanier($id): void
    {
        if ($this->autoriserClient() === null) {
            return;
        }
        if (!$this->verifierCsrf()) {
            return;
        }

        $produitId = (int) $id;
        $input = $this->app->request()->data->getData();
        $quantite = isset($input['quantite']) && is_string($input['quantite'])
            ? filter_var($input['quantite'], FILTER_VALIDATE_INT)
            : false;
        if ($produitId < 1 || $quantite === false || $quantite < 1 || $quantite > 99) {
            $this->app->halt(400, 'Produit ou quantité invalide.');
            return;
        }
        if (!$this->commandeModel->produitDisponible($produitId)) {
            $this->app->halt(404, 'Produit indisponible.');
            return;
        }

        $panier = $this->panierSession();
        $panier[$produitId] = min(99, ($panier[$produitId] ?? 0) + $quantite);
        $this->session->set('panier', $panier);
        $this->app->redirect('/panier');
    }

    /**
     * @param string|int $id
     */
    public function retirerDuPanier($id): void
    {
        if ($this->autoriserClient() === null) {
            return;
        }
        if (!$this->verifierCsrf()) {
            return;
        }

        $panier = $this->panierSession();
        unset($panier[(int) $id]);
        $this->session->set('panier', $panier);
        $this->app->redirect('/panier');
    }

    /**
     * @param string|int $id
     */
    public function modifierPanier($id): void
    {
        if ($this->autoriserClient() === null) {
            return;
        }
        if (!$this->verifierCsrf()) {
            return;
        }

        $input = $this->app->request()->data->getData();
        $quantite = isset($input['quantite']) && is_string($input['quantite'])
            ? filter_var($input['quantite'], FILTER_VALIDATE_INT)
            : false;
        $produitId = (int) $id;
        if ($quantite === false || $quantite < 1 || $quantite > 99
            || !$this->commandeModel->produitDisponible($produitId)
        ) {
            $this->app->halt(400, 'Produit ou quantité invalide.');
            return;
        }

        $panier = $this->panierSession();
        $panier[$produitId] = $quantite;
        $this->session->set('panier', $panier);
        $this->app->redirect('/panier');
    }

    public function creer(): void
    {
        $utilisateur = $this->autoriserClient();
        if ($utilisateur === null) {
            return;
        }
        if (!$this->verifierCsrf()) {
            return;
        }

        $panier = $this->panierSession();
        if ($panier === []) {
            $this->session->set('commande.message', 'Votre panier est vide.');
            $this->app->redirect('/panier');
            return;
        }

        try {
            $commandeId = $this->commandeModel->creer((int) $utilisateur['id'], $panier);
        } catch (\DomainException $exception) {
            $this->session->set('commande.message', $exception->getMessage());
            $this->app->redirect('/panier');
            return;
        }

        $this->session->delete('panier');
        $this->app->redirect('/commandes/' . $commandeId);
    }

    public function dashboard(): void
    {
        $utilisateur = $this->session->get('utilisateur');
        if (!is_array($utilisateur)
            || !in_array($utilisateur['role'] ?? null, ['admin', 'gestionnaire'], true)
        ) {
            if (!is_array($utilisateur)) {
                $this->app->redirect('/login');
            } else {
                $this->app->halt(403, 'Accès interdit');
            }
            return;
        }

        $periode = Periode::depuisRequete($this->app->request()->query->getData());
        $statistiques = $this->commandeModel->statistiquesTableauBord(
            $periode['debut'],
            $periode['fin'],
            $periode['jour_debut'],
            $periode['jour_fin'],
            $periode['debut_local'],
            $periode['fin_local']
        );
        $commandes = $this->commandeModel->rechercher(
            null,
            '',
            null,
            $periode['debut_local'],
            $periode['fin_local'],
            'id',
            'desc'
        );

        $this->app->render('gestion/dashboard', [
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
            'periode' => $periode,
            'statistiques' => $statistiques,
            'commandes' => array_slice($commandes, 0, 5),
        ]);
    }

    public function index(): void
    {
        $utilisateur = $this->session->get('utilisateur');
        if (!is_array($utilisateur)) {
            $this->app->redirect('/login');
            return;
        }

        $role = $utilisateur['role'] ?? null;
        if (!in_array($role, ['user', 'admin', 'gestionnaire'], true)) {
            $this->app->halt(403, 'Accès interdit');
            return;
        }

        $query = $this->app->request()->query->getData();
        $q = isset($query['q']) && is_string($query['q']) ? trim($query['q']) : '';
        $statut = isset($query['statut']) && is_string($query['statut'])
            ? $query['statut']
            : null;
        if ($statut !== null && !in_array($statut, ['draft', 'validated', 'delivered', 'cancelled'], true)) {
            $statut = null;
        }
        $debut = $this->dateValide($query['debut'] ?? null);
        $fin = $this->dateValide($query['fin'] ?? null);
        $tri = isset($query['tri']) && is_string($query['tri']) ? $query['tri'] : 'id';
        $ordre = isset($query['ordre']) && $query['ordre'] === 'asc' ? 'asc' : 'desc';

        $filtres = [
            'q' => $role === 'user' ? '' : $q,
            'statut' => $statut,
            'debut' => $debut,
            'fin' => $fin,
            'tri' => $tri,
            'ordre' => $ordre,
        ];
        $clientId = $role === 'user' ? (int) ($utilisateur['id'] ?? 0) : null;
        $qRecherche = $role === 'user' ? '' : $q;
        $commandes = $this->commandeModel->rechercher(
            $clientId,
            $qRecherche,
            $statut,
            $debut,
            $fin,
            $tri,
            $ordre
        );

        $this->app->render('commandes/index', [
            'commandes' => $commandes,
            'filtres' => $filtres,
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function details($id): void
    {
        $utilisateur = $this->session->get('utilisateur');
        if (!is_array($utilisateur)) {
            $this->app->redirect('/login');
            return;
        }
        $role = $utilisateur['role'] ?? null;
        if (!in_array($role, ['user', 'admin', 'gestionnaire'], true)) {
            $this->app->halt(403, 'Accès interdit');
            return;
        }

        $detail = $this->commandeModel->trouverDetail(
            (int) $id,
            $role === 'user' ? (int) ($utilisateur['id'] ?? 0) : null
        );
        if ($detail === null) {
            $this->app->halt(404, 'Commande introuvable');
            return;
        }

        $this->app->render('commandes/details', [
            'commande' => $detail['commande'],
            'lignes' => $detail['lignes'],
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function modifierLigne($id): void
    {
        $utilisateur = $this->autoriserClient();
        if ($utilisateur === null || !$this->verifierCsrf()) {
            return;
        }

        $input = $this->app->request()->data->getData();
        $ligneId = isset($input['ligne_id']) && is_string($input['ligne_id'])
            ? filter_var($input['ligne_id'], FILTER_VALIDATE_INT)
            : false;
        $quantite = isset($input['quantite']) && is_string($input['quantite'])
            ? filter_var($input['quantite'], FILTER_VALIDATE_INT)
            : false;
        if ($ligneId === false || $quantite === false || $quantite < 1 || $quantite > 99) {
            $this->app->halt(400, 'Quantité invalide.');
            return;
        }

        if (!$this->commandeModel->modifierQuantite((int) $id, (int) $utilisateur['id'], $ligneId, $quantite)) {
            $this->app->halt(404, 'Ligne introuvable ou commande non modifiable.');
            return;
        }
        $this->app->redirect('/commandes/' . (int) $id);
    }

    /**
     * @param string|int $id
     */
    public function supprimerLigne($id): void
    {
        $utilisateur = $this->autoriserClient();
        if ($utilisateur === null || !$this->verifierCsrf()) {
            return;
        }

        $input = $this->app->request()->data->getData();
        $ligneId = isset($input['ligne_id']) && is_string($input['ligne_id'])
            ? filter_var($input['ligne_id'], FILTER_VALIDATE_INT)
            : false;
        if ($ligneId === false
            || !$this->commandeModel->supprimerLigne((int) $id, (int) $utilisateur['id'], $ligneId)
        ) {
            $this->app->halt(404, 'Ligne introuvable ou commande non modifiable.');
            return;
        }
        $this->app->redirect('/commandes/' . (int) $id);
    }

    /**
     * @param string|int $id
     */
    public function annulerBrouillon($id): void
    {
        $utilisateur = $this->autoriserClient();
        if ($utilisateur === null || !$this->verifierCsrf()) {
            return;
        }

        if (!$this->commandeModel->annulerBrouillon((int) $id, (int) $utilisateur['id'])) {
            $this->app->halt(403, 'Cette commande ne peut pas être annulée.');
            return;
        }
        $this->app->redirect('/commandes/' . (int) $id);
    }

    /**
     * @param string|int $id
     */
    public function changerStatut($id): void
    {
        if ($this->autoriserGestionnaire() === null || !$this->verifierCsrf()) {
            return;
        }

        $input = $this->app->request()->data->getData();
        $statut = $input['status'] ?? null;
        if (!is_string($statut) || !$this->commandeModel->changerStatut((int) $id, $statut)) {
            $this->app->halt(400, 'Transition de statut invalide.');
            return;
        }
        $this->app->redirect('/commandes/' . (int) $id);
    }

    /**
     * @param string|int $id
     */
    public function annulerParGestionnaire($id): void
    {
        if ($this->autoriserGestionnaire() === null || !$this->verifierCsrf()) {
            return;
        }
        if (!$this->commandeModel->annulerParGestionnaire((int) $id)) {
            $this->app->halt(400, 'Cette commande ne peut pas être annulée.');
            return;
        }
        $this->app->redirect('/commandes/' . (int) $id);
    }

    /** @return array<string,mixed>|null */
    private function autoriserClient(): ?array
    {
        $utilisateur = $this->session->get('utilisateur');
        if (!is_array($utilisateur)) {
            $this->app->redirect('/login');
            return null;
        }
        if (($utilisateur['role'] ?? null) !== 'user') {
            $this->app->halt(403, 'Seuls les clients peuvent commander.');
            return null;
        }

        return $utilisateur;
    }

    /** @return array<string,mixed>|null */
    private function autoriserGestionnaire(): ?array
    {
        $utilisateur = $this->session->get('utilisateur');
        if (!is_array($utilisateur)) {
            $this->app->redirect('/login');
            return null;
        }
        if (!in_array($utilisateur['role'] ?? null, ['admin', 'gestionnaire'], true)) {
            $this->app->halt(403, 'Accès interdit');
            return null;
        }

        return $utilisateur;
    }

    private function verifierCsrf(): bool
    {
        $input = $this->app->request()->data->getData();
        $soumis = $input['csrf_token'] ?? null;
        $stocke = $this->session->get('security.csrf_token');
        if (is_string($soumis) && is_string($stocke) && $soumis !== '' && hash_equals($stocke, $soumis)) {
            return true;
        }

        $this->app->halt(403, 'Jeton de sécurité invalide');
        return false;
    }

    /** @return array<int,int> */
    private function panierSession(): array
    {
        $panier = $this->session->get('panier');
        if (!is_array($panier)) {
            return [];
        }

        $valide = [];
        foreach ($panier as $id => $quantite) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id)))
                && is_int($quantite)
                && (int) $id > 0
                && $quantite > 0
            ) {
                $valide[(int) $id] = min(99, $quantite);
            }
        }

        return $valide;
    }

    private function dateValide(mixed $valeur): ?string
    {
        if (!is_string($valeur) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur)) {
            return null;
        }
        $parts = explode('-', $valeur);
        if (count($parts) !== 3 || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            return null;
        }

        return $valeur;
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
        $message = $this->session->get('commande.message');
        $this->session->delete('commande.message');

        return is_string($message) ? $message : null;
    }
}
