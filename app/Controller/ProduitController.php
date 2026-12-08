<?php

namespace App\Controller;

use App\Model\ProduitModel;
use flight\database\SimplePdo;
use flight\Session;
use Twig\Environment;

class ProduitController
{
    private ProduitModel $produitModel;
    private Environment $twig;
    private Session $session;

    public function __construct(SimplePdo $db, Environment $twig, Session $session)
    {
        $this->produitModel = new ProduitModel($db);
        $this->twig = $twig;
        $this->session = $session;
    }

    public function index(): void
    {
        $produits = $this->produitModel->trouverTous();

        echo $this->twig->render(
            'produits/index.twig',
            [
                'produits' => $produits,
                'utilisateur' => $this->session->get('utilisateur'),
                'csrf_token' => (string) $this->session->get('security.csrf_token', ''),
            ]
        );
    }
}
