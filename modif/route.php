<?php
use App\Controller\ProduitController;

if (DatabaseFactory::isEnabled($config)) {
    $router->get('/produits', [ProduitController::class, 'index']);
}

$router->get('/produits', [
    $produitController,
    'index'
]);