<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Auth;

/** Réservé aux gestionnaires et aux administrateurs. */
class ManagerMiddleware extends RoleMiddleware
{
    protected function allowedRoles(): array
    {
        return [Auth::GESTIONNAIRE, Auth::ADMINISTRATEUR];
    }
}
