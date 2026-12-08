<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\PostController;
use App\Controller\SecurityController;
use App\Controller\ProduitController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [SecurityController::class, 'login_page']);
    $router->get('/home', [HomeController::class, 'index']);
    $router->get('/produits', [ProduitController::class, 'index']);
    $router->get('/login_form', [SecurityController::class, 'login_page']);
    $router->get('/inscription', [SecurityController::class, 'inscriptionForm']);
    $router->post('/inscription', [SecurityController::class, 'inscription']);
    $router->post('/login', [SecurityController::class, 'login']);
    $router->post('/logout', [SecurityController::class, 'logout']);
    

    // Posts demo requires SimplePdo (PostController). Skip when DB is disabled.
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);

        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });
    }
}, [SecurityHeadersMiddleware::class]);
