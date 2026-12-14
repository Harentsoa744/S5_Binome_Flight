<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\ProduitModel;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\UploadedFile;
use flight\Session;
use RuntimeException;
use Twig\Environment;

class ProduitController
{
    use AfficheErreurs;
    private Engine $app;
    private ProduitModel $produitModel;
    private Environment $twig;
    private Session $session;

    public function __construct(Engine $app, SimplePdo $db, Environment $twig, Session $session)
    {
        $this->app = $app;
        $this->produitModel = new ProduitModel($db);
        $this->twig = $twig;
        $this->session = $session;
    }

    public function index(): void
    {
        $filtres = $this->filtresDemandes();
        $pagination = $this->produitModel->trouverPage(
            $this->requestedPage(),
            8,
            true,
            $filtres['q'],
            $filtres['categorie'],
            $filtres['tri'],
            $filtres['ordre']
        );
        $query = $this->app->request()->query->getData();

        if (($query['fragment'] ?? null) === '1') {
            echo $this->twig->render('produits/_liste.twig', [
                'pagination' => $pagination,
                'filtres' => $filtres,
                'utilisateur' => $this->session->get('utilisateur'),
                'csrf_token' => $this->csrfToken(),
            ]);
            return;
        }

        $this->app->render('produits/index', [
            'pagination' => $pagination,
            'filtres' => $filtres,
            'categories' => $this->produitModel->trouverCategories(),
            'utilisateur' => $this->session->get('utilisateur'),
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    public function gestionProduits(): void
    {
        $utilisateur = $this->autoriserGestion();
        if ($utilisateur === null) {
            return;
        }

        $this->app->render('gestion/produits', [
            'produits' => $this->produitModel->trouverTous(),
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function details($id): void
    {
        $produit = $this->produitModel->trouverDetailParId((int) $id);
        $utilisateur = $this->session->get('utilisateur');
        $peutVoirIndisponible = is_array($utilisateur)
            && in_array($utilisateur['role'] ?? null, ['admin', 'gestionnaire'], true);
        if ($produit === null || ((int) $produit['disponible'] !== 1 && !$peutVoirIndisponible)) {
            $this->rendreProduitIntrouvable();
            return;
        }

        $contexte = $this->contexteListe($this->app->request()->query->getData());
        $this->app->render('produits/details', [
            'produit' => $produit,
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
            'retour_query' => http_build_query($contexte),
            'retour_gestion' => ($contexte['origine'] ?? null) === 'gestion',
        ]);
    }

    public function ajouterForm(): void
    {
        $utilisateur = $this->autoriserGestion();
        if ($utilisateur === null) {
            return;
        }

        $this->rendreFormulaire(null, $utilisateur);
    }

    public function ajouter(): void
    {
        $utilisateur = $this->autoriserGestion();
        if ($utilisateur === null) {
            return;
        }

        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken($input)) {
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return;
        }
        $produit = $this->validerProduit($input, null);
        if (is_string($produit)) {
            $this->rendreFormulaire(null, $utilisateur, $input, $produit, 422);
            return;
        }

        try {
            $produit['image'] = $this->enregistrerImage(null);
        } catch (RuntimeException $exception) {
            $this->rendreFormulaire(null, $utilisateur, $input, $exception->getMessage(), 422);
            return;
        }

        $this->produitModel->creer($produit);
        $this->session->set('ui.flash', ['message' => 'Le produit a été ajouté.', 'type' => 'success']);
        $this->redirigerVersProduits($input);
    }

    /**
     * @param string|int $id
     */
    public function modifierForm($id): void
    {
        $utilisateur = $this->autoriserGestion();
        if ($utilisateur === null) {
            return;
        }

        $produit = $this->produitModel->trouverParId((int) $id);
        if ($produit === null) {
            $this->rendreProduitIntrouvable();
            return;
        }

        $this->rendreFormulaire($produit, $utilisateur);
    }

    /**
     * @param string|int $id
     */
    public function modifier($id): void
    {
        $utilisateur = $this->autoriserGestion();
        if ($utilisateur === null) {
            return;
        }

        $productId = (int) $id;
        $existant = $this->produitModel->trouverParId($productId);
        if ($existant === null) {
            $this->rendreProduitIntrouvable();
            return;
        }

        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken($input)) {
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return;
        }
        $produit = $this->validerProduit($input, $existant);
        if (is_string($produit)) {
            $this->rendreFormulaire($existant, $utilisateur, $input, $produit, 422);
            return;
        }

        try {
            $produit['image'] = $this->enregistrerImage($existant['image']);
        } catch (RuntimeException $exception) {
            $this->rendreFormulaire($existant, $utilisateur, $input, $exception->getMessage(), 422);
            return;
        }

        $this->produitModel->modifier($productId, $produit);
        $this->session->set('ui.flash', ['message' => 'Le produit a été modifié.', 'type' => 'success']);
        $this->redirigerVersProduits($input);
    }

    /**
     * @param string|int $id
     */
    public function changerDisponibilite($id): void
    {
        $utilisateur = $this->autoriserGestion();
        if ($utilisateur === null) {
            return;
        }

        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken($input)) {
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return;
        }

        $disponible = $input['disponible'] ?? null;
        if (!is_string($disponible) || !in_array($disponible, ['0', '1'], true)) {
            $this->erreur(400, 'État de disponibilité invalide');
            return;
        }

        $productId = (int) $id;
        if ($this->produitModel->trouverParId($productId) === null) {
            $this->rendreProduitIntrouvable();
            return;
        }

        if (!$this->produitModel->changerDisponibilite($productId, (int) $disponible)) {
            $this->erreur(500, 'Une erreur est survenue.');
            return;
        }

        $this->session->set('ui.flash', [
            'message' => 'La disponibilité du produit a été mise à jour.',
            'type' => 'success',
        ]);
        $this->app->redirect('/gestion/produits');
    }

    /**
     * @param string|int $id
     */
    public function supprimer($id): void
    {
        $utilisateur = $this->autoriserGestion();
        if ($utilisateur === null) {
            return;
        }

        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken($input)) {
            $this->erreur(403, 'Votre session a expiré ou le formulaire n’est plus valide. Rechargez la page et recommencez.');
            return;
        }

        if (!$this->produitModel->supprimerLogiquement((int) $id)) {
            $this->session->set('ui.flash', [
                'message' => 'Ce produit est introuvable ou déjà dans la corbeille.',
                'type' => 'danger',
            ]);
            $this->app->redirect('/gestion/produits');
            return;
        }

        $this->session->set('ui.flash', [
            'message' => 'Le produit a été placé dans la corbeille.',
            'type' => 'success',
        ]);
        $this->app->redirect('/gestion/produits');
    }

    /**
     * @param array<string, mixed> $input
     * @param array{id:int,nom:string,description:string|null,prix:float,image:string|null,disponible:int,stock?:int,categorie_id:int|null}|null $existant
     * @return array{nom:string,description:string,prix:float,categorie_id:int|null,image:string|null,disponible:int,stock:int}|string
     */
    private function validerProduit(array $input, ?array $existant): array|string
    {
        $nom = isset($input['nom']) && is_string($input['nom']) ? trim($input['nom']) : '';
        $description = isset($input['description']) && is_string($input['description'])
            ? trim($input['description'])
            : '';
        $prixTexte = isset($input['prix']) && is_string($input['prix']) ? $input['prix'] : '';
        $stockTexte = isset($input['stock']) && is_string($input['stock']) ? $input['stock'] : '';
        $categorieTexte = isset($input['categorie_id']) && is_string($input['categorie_id'])
            ? $input['categorie_id']
            : '';
        $disponibleTexte = isset($input['disponible']) && is_string($input['disponible'])
            ? $input['disponible']
            : '0';
        $prix = filter_var($prixTexte, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($stockTexte, FILTER_VALIDATE_INT);

        if ($nom === '' || strlen($nom) > 160) {
            return 'Le nom du produit est obligatoire (160 caractères maximum).';
        }
        if ($prix === false || !is_finite((float) $prix) || (float) $prix < 0) {
            return 'Saisissez un prix valide et positif ou nul.';
        }
        if ($stock === false || $stock < 0) {
            return 'Saisissez un stock entier positif ou nul.';
        }
        if (!in_array($disponibleTexte, ['0', '1'], true)) {
            return 'La disponibilité du produit est invalide.';
        }

        $categorieId = null;
        if ($categorieTexte !== '') {
            $validatedCategory = filter_var($categorieTexte, FILTER_VALIDATE_INT);
            if ($validatedCategory === false || !$this->produitModel->categorieExiste($validatedCategory)) {
                return 'Sélectionnez une catégorie valide.';
            }
            $categorieId = $validatedCategory;
        }

        return [
            'nom' => $nom,
            'description' => $description,
            'prix' => (float) $prix,
            'categorie_id' => $categorieId,
            'image' => $existant['image'] ?? null,
            'disponible' => (int) $disponibleTexte,
            'stock' => (int) $stock,
        ];
    }

    /**
     * @param array{id:int,nom:string,description:string|null,prix:float,image:string|null,disponible:int,stock?:int,categorie_id:int|null}|null $produit
     * @param array<string, mixed> $input
     * @param array<string, mixed> $utilisateur
     */
    private function rendreFormulaire(
        ?array $produit,
        array $utilisateur,
        array $input = [],
        ?string $erreur = null,
        int $status = 200
    ): void {
        $this->app->response()->status($status);
        $contexte = $this->contexteListe(
            $input !== [] ? $input : $this->app->request()->query->getData()
        );
        $this->app->render('produits/formulaire', [
            'produit' => $produit,
            'form' => [
                'nom' => $this->inputString($input, 'nom', $produit['nom'] ?? ''),
                'description' => $this->inputString($input, 'description', $produit['description'] ?? ''),
                'prix' => $this->inputString($input, 'prix', (string) ($produit['prix'] ?? '')),
                'categorie_id' => $this->inputString($input, 'categorie_id', (string) ($produit['categorie_id'] ?? '')),
                'disponible' => $this->inputString($input, 'disponible', (string) ($produit['disponible'] ?? 1)),
                'stock' => $this->inputString($input, 'stock', (string) ($produit['stock'] ?? 0)),
            ],
            'categories' => $this->produitModel->trouverCategories(),
            'erreur' => $erreur,
            'utilisateur' => $utilisateur,
            'csrf_token' => $this->csrfToken(),
            'retour_query' => http_build_query($contexte),
            'retour_gestion' => ($contexte['origine'] ?? null) === 'gestion',
        ]);
    }

    private function rendreProduitIntrouvable(): void
    {
        $this->app->response()->status(404);
        $this->app->render('produits/introuvable', [
            'utilisateur' => $this->session->get('utilisateur'),
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    private function enregistrerImage(?string $imageExistante): ?string
    {
        $files = $this->app->request()->getUploadedFiles();
        $image = $files['image'] ?? null;
        if ($image === null) {
            return $imageExistante;
        }
        if (!$image instanceof UploadedFile) {
            throw new RuntimeException('Le fichier image fourni est invalide.');
        }
        if ($image->getError() === UPLOAD_ERR_NO_FILE) {
            return $imageExistante;
        }
        if ($image->getError() !== UPLOAD_ERR_OK || $image->getSize() > 2 * 1024 * 1024) {
            throw new RuntimeException('L’image doit faire 2 Mo maximum.');
        }

        $temporaire = $image->getTempName();
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($temporaire);
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $dimensions = @getimagesize($temporaire);
        if (!is_string($mime)
            || !isset($extensions[$mime])
            || $dimensions === false
            || $dimensions[0] > 6000
            || $dimensions[1] > 6000
            || $dimensions[0] * $dimensions[1] > 20000000
        ) {
            throw new RuntimeException('Formats acceptés : JPEG, PNG ou WebP, jusqu’à 20 mégapixels.');
        }

        $directory = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'produits';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Le dossier de stockage des images ne peut pas être créé.');
        }

        $nomFichier = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($temporaire, $directory . DIRECTORY_SEPARATOR . $nomFichier)) {
            throw new RuntimeException('L’image n’a pas pu être enregistrée.');
        }

        return 'produits/' . $nomFichier;
    }

    /** @return array<string, mixed>|null */
    private function autoriserGestion(): ?array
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

    private function requestedPage(): int
    {
        $query = $this->app->request()->query->getData();
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);

        return $page !== false ? max(1, $page) : 1;
    }

    /** @return array{q:string,categorie:int|null,tri:string,ordre:string} */
    private function filtresDemandes(): array
    {
        $query = $this->app->request()->query->getData();

        $q = isset($query['q']) && is_string($query['q']) ? trim($query['q']) : '';
        $categorie = isset($query['categorie']) && is_string($query['categorie'])
            ? filter_var($query['categorie'], FILTER_VALIDATE_INT)
            : false;
        $tri = isset($query['tri']) && is_string($query['tri']) ? $query['tri'] : 'categorie';

        return [
            'q' => $q,
            'categorie' => $categorie === false ? null : (int) $categorie,
            'tri' => $tri,
            'ordre' => isset($query['ordre']) && $query['ordre'] === 'desc' ? 'desc' : 'asc',
        ];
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

    /**
     * @param array<string, mixed> $input
     */
    private function hasValidCsrfToken(array $input): bool
    {
        $submitted = $input['csrf_token'] ?? null;
        $stored = $this->session->get('security.csrf_token');

        return is_string($submitted)
            && is_string($stored)
            && $submitted !== ''
            && $stored !== ''
            && hash_equals($stored, $submitted);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function inputString(array $input, string $key, string $fallback): string
    {
        return isset($input[$key]) && is_string($input[$key]) ? $input[$key] : $fallback;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, int|string>
     */
    private function contexteListe(array $values): array
    {
        $retourQuery = $values['retour_query'] ?? null;
        if (is_string($retourQuery) && $retourQuery !== '') {
            $parsed = [];
            parse_str($retourQuery, $parsed);
            $values = [];
            foreach ($parsed as $key => $value) {
                if (is_string($key)) {
                    $values[$key] = $value;
                }
            }
        }

        $context = [];
        foreach (['q', 'tri', 'ordre'] as $key) {
            if (isset($values[$key]) && is_string($values[$key]) && $values[$key] !== '') {
                $context[$key] = $values[$key];
            }
        }
        if (isset($values['tri']) && is_string($values['tri'])
            && !in_array($values['tri'], ['categorie', 'nom', 'prix'], true)
        ) {
            unset($context['tri']);
        }
        if (isset($values['ordre']) && is_string($values['ordre'])
            && !in_array($values['ordre'], ['asc', 'desc'], true)
        ) {
            unset($context['ordre']);
        }
        if (isset($values['origine']) && $values['origine'] === 'gestion') {
            $context['origine'] = 'gestion';
        }

        if (isset($values['categorie']) && is_string($values['categorie'])) {
            $categorie = filter_var($values['categorie'], FILTER_VALIDATE_INT);
            if ($categorie !== false && $categorie > 0) {
                $context['categorie'] = $categorie;
            }
        }

        if (isset($values['page']) && is_string($values['page'])) {
            $page = filter_var($values['page'], FILTER_VALIDATE_INT);
            if ($page !== false && $page > 1) {
                $context['page'] = $page;
            }
        }

        return $context;
    }

    /** @param array<string, mixed> $input */
    private function redirigerVersProduits(array $input): void
    {
        $context = $this->contexteListe($input);
        if (($context['origine'] ?? null) === 'gestion') {
            $this->app->redirect('/gestion/produits');
            return;
        }

        unset($context['origine']);
        $query = http_build_query($context);
        $this->app->redirect('/produits' . ($query !== '' ? '?' . $query : ''));
    }
}
