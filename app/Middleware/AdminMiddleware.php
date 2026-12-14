<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Auth;

/** Réservé exclusivement aux administrateurs. */
class AdminMiddleware extends RoleMiddleware
{
    protected function allowedRoles(): array
    {
        return [Auth::ADMINISTRATEUR];
    }
}
