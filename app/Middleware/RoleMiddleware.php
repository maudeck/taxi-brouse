<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Auth;
use App\Utils\Config;
use flight\Engine;
use Twig\Environment;

/**
 * Bloque une route selon le rôle : visiteur → connexion, rôle insuffisant → 403.
 */
abstract class RoleMiddleware
{
    /** @var Engine */
    private $app;

    /** @var Auth */
    private $auth;

    /** @var Config */
    private $config;

    /** @var Environment */
    private $twig;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Auth $auth, Config $config, Environment $twig)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->config = $config;
        $this->twig = $twig;
    }

    /**
     * @return array<int, string>
     */
    abstract protected function allowedRoles(): array;

    /**
     * halt() termine la requête : redirect() seul laisserait le contrôleur
     * s'exécuter. Le false bloque aussi la route si halt() ne quittait pas.
     *
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        if ($this->auth->user() === null) {
            $this->app->response()->header('Location', $this->config->baseUrl() . 'connexion');
            $this->app->halt(303);
            return false;
        }

        if (!$this->auth->hasRole($this->allowedRoles())) {
            $this->app->halt(403, $this->twig->render('errors/forbidden.twig'));
            return false;
        }

        return true;
    }
}
