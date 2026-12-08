<?php

namespace App\Controller;

use App\Model\ProduitModel;
use Twig\Environment;
use flight\database\SimplePdo;

class ProduitController
{
    private ProduitModel $produitModel;
    private Environment $twig;

    public function __construct(SimplePdo $db, Environment $twig)
    {
        $this->produitModel = new ProduitModel($db);
        $this->twig = $twig;
    }

    public function index(): void
    {
        $produits = $this->produitModel->trouverTous();

        echo $this->twig->render(
            'produits/index.twig',
            [
                'produits' => $produits
            ]
        );
    }
}
