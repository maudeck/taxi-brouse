<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\AccountController;
use App\Controller\AuditController;
use App\Controller\AuthController;
use App\Controller\AdminAuditController;
use App\Controller\DashboardController;
use App\Controller\CustomerPagesController;
use App\Controller\DepartureController;
use App\Controller\DriverController;
use App\Controller\HomeController;
use App\Controller\ProfileController;
use App\Controller\ReservationController;
use App\Controller\RouteController;
use App\Controller\TrashController;
use App\Controller\VehicleController;
use App\Controller\ClientController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthenticatedMiddleware;
use App\Middleware\ManagerMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);

    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/inscription', [AuthController::class, 'registerForm']);
        $router->post('/inscription', [AuthController::class, 'register']);
        $router->get('/connexion', [AuthController::class, 'loginForm']);
        $router->post('/connexion', [AuthController::class, 'login']);
        $router->get('/mot-de-passe-oublie', [AuthController::class, 'forgotPasswordForm']);
        $router->post('/mot-de-passe-oublie', [AuthController::class, 'requestPasswordReset']);
        $router->get('/reinitialiser-mot-de-passe', [AuthController::class, 'resetPasswordForm']);
        $router->post('/reinitialiser-mot-de-passe', [AuthController::class, 'resetPassword']);
        $router->get('/verifier-email', [AuthController::class, 'verifyEmail']);
        $router->post('/verification-email/renvoyer', [AuthController::class, 'resendVerification']);

        // Toute personne connectée
        $router->group('', function (Router $router) {
            $router->post('/deconnexion', [AuthController::class, 'logout']);
        }, [AuthenticatedMiddleware::class]);

        // Gestionnaire et administrateur
        $router->group('/tableau-de-bord', function (Router $router) {
            $router->get('', [DashboardController::class, 'index']);
        }, [ManagerMiddleware::class]);

        $router->group('/admin', function (Router $router) {
            $router->get('/journal-comptes', [AdminAuditController::class, 'index']);
        }, [AdminMiddleware::class]);

        $router->group('/clients', function (Router $router) {
            $router->get('', [ClientController::class, 'index']);
            $router->get('/create', [ClientController::class, 'create']);
            $router->post('', [ClientController::class, 'store']);
            $router->get('/@id:[0-9]+', [ClientController::class, 'show']);
            $router->get('/@id:[0-9]+/edit', [ClientController::class, 'edit']);
            $router->post('/@id:[0-9]+', [ClientController::class, 'update']);
            $router->get('/@id:[0-9]+/delete', [ClientController::class, 'deleteConfirm']);
            $router->post('/@id:[0-9]+/delete', [ClientController::class, 'delete']);
        }, [ManagerMiddleware::class]);

        // Les utilisateurs connectés consultent les départs ; gestionnaires et
        // administrateurs les créent et les modifient.
        $router->group('/departs', function (Router $router) {
            $router->get('', [DepartureController::class, 'index']);
            $router->get('/@id:[0-9]+', [DepartureController::class, 'show']);
        }, [AuthenticatedMiddleware::class]);

        $router->group('', function (Router $router) {
            $router->get('/destinations', [CustomerPagesController::class, 'destinations']);
            $router->get('/offres', [CustomerPagesController::class, 'offers']);
            $router->get('/aide', [CustomerPagesController::class, 'help']);
        }, [AuthenticatedMiddleware::class]);

        $router->group('/profil', function (Router $router) {
            $router->get('', [ProfileController::class, 'index']);
            $router->post('', [ProfileController::class, 'update']);
            $router->post('/mot-de-passe', [ProfileController::class, 'updatePassword']);
        }, [AuthenticatedMiddleware::class]);

        $router->group('/departs', function (Router $router) {
            $router->get('/create', [DepartureController::class, 'create']);
            $router->post('', [DepartureController::class, 'store']);
            $router->get('/@id:[0-9]+/edit', [DepartureController::class, 'edit']);
            $router->post('/@id:[0-9]+', [DepartureController::class, 'update']);
            $router->get('/@id:[0-9]+/delete', [DepartureController::class, 'deleteConfirm']);
            $router->post('/@id:[0-9]+/delete', [DepartureController::class, 'delete']);
        }, [ManagerMiddleware::class]);

        $resources = [
            '/trajets' => RouteController::class,
            '/vehicules' => VehicleController::class,
            '/chauffeurs' => DriverController::class,
        ];
        foreach ($resources as $path => $controller) {
            $router->group($path, function (Router $router) use ($controller) {
                $router->get('', [$controller, 'index']);
                $router->get('/create', [$controller, 'create']);
                $router->post('', [$controller, 'store']);
                $router->get('/@id:[0-9]+/edit', [$controller, 'edit']);
                $router->post('/@id:[0-9]+', [$controller, 'update']);
                $router->get('/@id:[0-9]+/delete', [$controller, 'archiveConfirm']);
                $router->post('/@id:[0-9]+/delete', [$controller, 'archive']);
            }, [ManagerMiddleware::class]);
        }

        $router->group('/admin/comptes', function (Router $router) {
            $router->get('', [AccountController::class, 'index']);
            $router->post('/@id:[0-9]+/role', [AccountController::class, 'changeRole']);
            $router->get('/@id:[0-9]+/desactiver', [AccountController::class, 'disableConfirm']);
            $router->post('/@id:[0-9]+/desactiver', [AccountController::class, 'disable']);
        }, [AdminMiddleware::class]);

        $router->group('/admin/journal', function (Router $router) {
            $router->get('', [AuditController::class, 'index']);
        }, [AdminMiddleware::class]);

        $router->group('/corbeille', function (Router $router) {
            $router->get('', [TrashController::class, 'index']);
            $router->post('/@type:[a-z]+/@id:[0-9]+/restaurer', [TrashController::class, 'restore']);
        }, [ManagerMiddleware::class]);

        $router->group('/corbeille', function (Router $router) {
            $router->get('/@type:[a-z]+/@id:[0-9]+/supprimer', [TrashController::class, 'deleteConfirm']);
            $router->post('/@type:[a-z]+/@id:[0-9]+/supprimer', [TrashController::class, 'delete']);
        }, [AdminMiddleware::class]);

        // Le contrôleur vérifie en plus à qui appartient la réservation
        $router->group('/reservations', function (Router $router) {
            $router->get('', [ReservationController::class, 'index']);
            $router->get('/create', [ReservationController::class, 'create']);
            $router->post('', [ReservationController::class, 'store']);
            $router->get('/@id:[0-9]+', [ReservationController::class, 'show']);
            $router->get('/@id:[0-9]+/edit', [ReservationController::class, 'edit']);
            $router->post('/@id:[0-9]+', [ReservationController::class, 'update']);
            $router->post('/@id:[0-9]+/statut', [ReservationController::class, 'changeStatus']);
        }, [AuthenticatedMiddleware::class]);
    }
}, [SecurityHeadersMiddleware::class]);
