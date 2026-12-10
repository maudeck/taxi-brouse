<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Auth;

/** Réservé aux personnes connectées, quel que soit leur rôle. */
class AuthenticatedMiddleware extends RoleMiddleware
{
    protected function allowedRoles(): array
    {
        return [Auth::UTILISATEUR, Auth::GESTIONNAIRE, Auth::ADMINISTRATEUR];
    }
}
