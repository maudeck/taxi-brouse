<?php

declare(strict_types=1);

namespace App\Controller;

/** Trajets (liaisons entre deux villes). */
class RouteController extends ResourceController
{
    protected function table(): string
    {
        return 'trajets';
    }

    protected function departureColumn(): string
    {
        return 'trajet_id';
    }

    protected function labels(): array
    {
        return [
            'list' => 'Trajets',
            'one' => 'le trajet',
            'new' => 'Ajouter un trajet',
            'empty' => 'Aucun trajet pour le moment.',
        ];
    }

    protected function fields(): array
    {
        return [
            'ville_depart' => ['label' => 'Ville de départ', 'type' => 'text', 'max' => 100],
            'ville_arrivee' => ['label' => 'Ville d’arrivée', 'type' => 'text', 'max' => 100],
            'duree_minutes' => ['label' => 'Durée (minutes)', 'type' => 'number', 'max' => 10080],
        ];
    }

    protected function nameSql(): string
    {
        return "ville_depart || ' → ' || ville_arrivee";
    }

    protected function validate(array $values, ?int $id): array
    {
        if (strcasecmp($values['ville_depart'], $values['ville_arrivee']) === 0) {
            return ['ville_arrivee' => 'Choisissez deux villes différentes.'];
        }

        return [];
    }

    protected function duplicateError(): array
    {
        return ['ville_arrivee' => 'Ce trajet existe déjà, peut-être dans la corbeille.'];
    }
}
