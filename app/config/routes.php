<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \flight\Session $session
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\AdminController;
use App\Controller\PostController;
use App\Controller\SecurityController;
use App\Controller\ProduitController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\Engine;
use flight\Session;
use flight\net\Router;

$router->group('', function (Router $router) use ($config, $app, $session) {
    $router->get('/', [SecurityController::class, 'loginForm']);
    $router->get('/login', [SecurityController::class, 'loginForm']);
    $router->get('/home', [HomeController::class, 'index']);
    $router->get('/produits', [ProduitController::class, 'index']);
    $router->get('/produits/ajouter', [ProduitController::class, 'ajouterForm']);
    $router->post('/produits/ajouter', [ProduitController::class, 'ajouter']);
    $router->get('/produits/@id:[0-9]+/modifier', [ProduitController::class, 'modifierForm']);
    $router->post('/produits/@id:[0-9]+/modifier', [ProduitController::class, 'modifier']);
    $router->get('/produits/@id:[0-9]+', [ProduitController::class, 'details']);
    $router->get('/login_form', [SecurityController::class, 'loginForm']);
    $router->get('/inscription', [SecurityController::class, 'inscriptionForm']);
    $router->post('/inscription', [SecurityController::class, 'inscription']);
    $router->post('/login', [SecurityController::class, 'login']);
    $router->post('/logout', [SecurityController::class, 'logout']);
    $router->get('/admin', [AdminController::class, 'index']);
    $router->get('/admin/utilisateurs', [AdminController::class, 'utilisateurs']);
    $router->post('/admin/utilisateurs/@id:[0-9]+/role', [AdminController::class, 'modifierRole']);
    $router->get('/gestion', function () use ($app, $session) {
        $utilisateur = verifierAcces($app, $session, ['admin', 'gestionnaire']);
        if ($utilisateur === null) {
            return;
        }

        $app->render('gestion/dashboard', [
            'utilisateur' => $utilisateur,
            'csrf_token' => (string) $session->get('security.csrf_token', ''),
        ]);
    });
    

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

/**
 * @param list<string> $roles
 * @return array<string, mixed>|null
 */
function verifierAcces(Engine $app, Session $session, array $roles = []): ?array
{
    $utilisateur = $session->get('utilisateur');

    if (!is_array($utilisateur)) {
        $app->redirect('/login');
        return null;
    }

    $role = $utilisateur['role'] ?? null;
    if ($roles !== [] && (!is_string($role) || !in_array($role, $roles, true))) {
        $app->halt(403, 'Accès interdit');
        return null;
    }

    return $utilisateur;
}