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
use App\Controller\ClientController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);

    // Posts demo requires SimplePdo (PostController). Skip when DB is disabled.
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);
        $router->get('/clients', [ClientController::class, 'index']);
        $router->get('/clients/create', [ClientController::class, 'create']);
        $router->post('/clients', [ClientController::class, 'store']);
        $router->get('/clients/@id:[0-9]+', [ClientController::class, 'show']);
        $router->get('/clients/@id:[0-9]+/edit', [ClientController::class, 'edit']);
        $router->post('/clients/@id:[0-9]+', [ClientController::class, 'update']);
        $router->get('/clients/@id:[0-9]+/delete', [ClientController::class, 'deleteConfirm']);
        $router->post('/clients/@id:[0-9]+/delete', [ClientController::class, 'delete']);

        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });
    }
}, [SecurityHeadersMiddleware::class]);
