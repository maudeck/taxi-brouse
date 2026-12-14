<?php

declare(strict_types=1);

namespace App\Controller;

/** Véhicules. */
class VehicleController extends ResourceController
{
    protected function table(): string
    {
        return 'vehicules';
    }

    protected function departureColumn(): string
    {
        return 'vehicule_id';
    }

    protected function labels(): array
    {
        return [
            'list' => 'Véhicules',
            'one' => 'le véhicule',
            'new' => 'Ajouter un véhicule',
            'empty' => 'Aucun véhicule pour le moment.',
        ];
    }

    protected function fields(): array
    {
        return [
            'immatriculation' => ['label' => 'Immatriculation', 'type' => 'text', 'max' => 20],
            'modele' => ['label' => 'Modèle', 'type' => 'text', 'max' => 100],
            'nombre_places' => ['label' => 'Nombre de places', 'type' => 'number', 'max' => 100],
        ];
    }

    protected function nameSql(): string
    {
        return "immatriculation || ' — ' || modele";
    }

    protected function uppercaseFields(): array
    {
        return ['immatriculation'];
    }

    protected function validate(array $values, ?int $id): array
    {
        if ($id === null) {
            return [];
        }
        $row = $this->db->fetchRow(
            "SELECT COALESCE(MAX(capacite), 0) AS capacite FROM departs
             WHERE vehicule_id = ? AND deleted_at IS NULL AND statut = 'programme'
               AND date_arrivee_prevue > CURRENT_TIMESTAMP",
            [$id]
        );
        $needed = $row === null ? 0 : (int) $row['capacite'];
        if ((int) $values['nombre_places'] < $needed) {
            return ['nombre_places' => 'Un départ programmé utilise déjà ' . $needed . ' places de ce véhicule.'];
        }

        return [];
    }

    protected function duplicateError(): array
    {
        return ['immatriculation' => 'Cette immatriculation existe déjà, peut-être dans la corbeille.'];
    }
}
