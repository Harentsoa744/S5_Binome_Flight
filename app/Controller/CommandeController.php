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
    use AfficheErreurs;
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
            'request_key' => bin2hex(random_bytes(32)),
            'utilisateur' => $this->session->get('utilisateur'),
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
            $this->erreur(400, 'Produit ou quantité invalide.');
            return;
        }
        if (!$this->commandeModel->produitDisponible($produitId)) {
            $this->erreur(404, 'Produit indisponible.');
            return;
        }

        $panier = $this->panierSession();
        $panier[$produitId] = min(99, ($panier[$produitId] ?? 0) + $quantite);
        $this->session->set('panier', $panier);
        $this->definirFlash('Produit ajouté au panier.');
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
        $this->definirFlash('Produit retiré du panier.');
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
            $this->erreur(400, 'Produit ou quantité invalide.');
            return;
        }

        $panier = $this->panierSession();
        $panier[$produitId] = $quantite;
        $this->session->set('panier', $panier);
        $this->definirFlash('Quantité du panier mise à jour.');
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

        $input = $this->app->request()->data->getData();
        $requestKey = $input['request_key'] ?? null;
        if (!is_string($requestKey) || !preg_match('/\A[a-f0-9]{64}\z/', $requestKey)) {
            $this->erreur(400, 'La demande de commande est invalide. Rechargez la page et réessayez.');
            return;
        }

        try {
            $commandeId = $this->commandeModel->creer(
                (int) $utilisateur['id'],
                $this->panierSession(),
                $requestKey
            );
        } catch (\DomainException $exception) {
            $this->definirFlash($exception->getMessage(), 'danger');
            $this->app->redirect('/panier');
            return;
        }

        $this->session->delete('panier');
        $this->definirFlash('Votre commande a été créée.');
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
                $this->erreur(403, 'Vous n’avez pas les droits pour accéder à cette page.');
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
            'desc',
            5
        );

        $this->app->render('gestion/dashboard', [
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
            'periode' => $periode,
            'statistiques' => $statistiques,
            'commandes' => $commandes,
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
            $this->erreur(403, 'Vous n’avez pas les droits pour accéder à cette page.');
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
            $this->erreur(403, 'Vous n’avez pas les droits pour accéder à cette page.');
            return;
        }

        $detail = $this->commandeModel->trouverDetail(
            (int) $id,
            $role === 'user' ? (int) ($utilisateur['id'] ?? 0) : null
        );
        if ($detail === null) {
            $this->erreur(404, 'Commande introuvable');
            return;
        }

        $this->app->render('commandes/details', [
            'commande' => $detail['commande'],
            'lignes' => $detail['lignes'],
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
            'retour_query' => http_build_query(
                $this->contexteCommandes($this->app->request()->query->getData())
            ),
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
            $this->erreur(400, 'Quantité invalide.');
            return;
        }

        if (!$this->commandeModel->modifierQuantite((int) $id, (int) $utilisateur['id'], $ligneId, $quantite)) {
            $this->erreur(404, 'Ligne introuvable ou commande non modifiable.');
            return;
        }
        $this->definirFlash('Quantité de la commande mise à jour.');
        $this->redirigerVersCommande((int) $id, $input);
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
            $this->erreur(404, 'Ligne introuvable ou commande non modifiable.');
            return;
        }
        $this->definirFlash('Ligne retirée de la commande.');
        $this->redirigerVersCommande((int) $id, $input);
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
            $this->erreur(403, 'Cette commande ne peut pas être annulée.');
            return;
        }
        $this->definirFlash('Brouillon de commande annulé.');
        $this->redirigerVersCommande((int) $id, $this->app->request()->data->getData());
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
            $this->erreur(400, 'Transition de statut invalide.');
            return;
        }
        $this->definirFlash('Statut de la commande mis à jour.');
        $this->redirigerVersCommande((int) $id, $input);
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
            $this->erreur(400, 'Cette commande ne peut pas être annulée.');
            return;
        }
        $this->definirFlash('Commande annulée.');
        $this->redirigerVersCommande((int) $id, $this->app->request()->data->getData());
    }

    /**
     * @param string|int $id
     */
    public function supprimer($id): void
    {
        if ($this->autoriserGestionnaire() === null || !$this->verifierCsrf()) {
            return;
        }

        if (!$this->commandeModel->supprimerLogiquement((int) $id)) {
            $this->definirFlash(
                'Seules les commandes annulées peuvent être placées dans la corbeille.',
                'danger'
            );
            $this->redirigerVersCommande((int) $id, $this->app->request()->data->getData());
            return;
        }

        $this->definirFlash('La commande a été placée dans la corbeille.');
        $this->app->redirect('/commandes');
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
            $this->erreur(403, 'Seuls les clients peuvent commander.');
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
            $this->erreur(403, 'Vous n’avez pas les droits pour accéder à cette page.');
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

        $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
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

    private function definirFlash(string $message, string $type = 'success'): void
    {
        $this->session->set('ui.flash', [
            'message' => $message,
            'type' => $type,
        ]);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function contexteCommandes(array $values): array
    {
        $context = [];
        if (isset($values['q']) && is_string($values['q']) && $values['q'] !== '') {
            $context['q'] = $values['q'];
        }
        if (isset($values['statut'])
            && is_string($values['statut'])
            && in_array($values['statut'], ['draft', 'validated', 'delivered', 'cancelled'], true)
        ) {
            $context['statut'] = $values['statut'];
        }
        foreach (['debut', 'fin'] as $date) {
            $value = $this->dateValide($values[$date] ?? null);
            if ($value !== null) {
                $context[$date] = $value;
            }
        }
        if (isset($values['tri'])
            && is_string($values['tri'])
            && in_array($values['tri'], ['id', 'client', 'date', 'statut', 'total'], true)
        ) {
            $context['tri'] = $values['tri'];
        }
        if (isset($values['ordre']) && is_string($values['ordre'])
            && in_array($values['ordre'], ['asc', 'desc'], true)
        ) {
            $context['ordre'] = $values['ordre'];
        }

        return $context;
    }

    /** @param array<string, mixed> $input */
    private function redirigerVersCommande(int $id, array $input): void
    {
        $rawContext = $input['retour_query'] ?? null;
        $values = [];
        if (is_string($rawContext) && $rawContext !== '') {
            $parsed = [];
            parse_str($rawContext, $parsed);
            foreach ($parsed as $key => $value) {
                if (is_string($key)) {
                    $values[$key] = $value;
                }
            }
        }
        $query = http_build_query($this->contexteCommandes($values));
        $this->app->redirect('/commandes/' . $id . ($query !== '' ? '?' . $query : ''));
    }
}
