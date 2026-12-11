<?php

declare(strict_types=1);

namespace App\Controller;

/** Chauffeurs. */
class DriverController extends ResourceController
{
    protected function table(): string
    {
        return 'chauffeurs';
    }

    protected function departureColumn(): string
    {
        return 'chauffeur_id';
    }

    protected function labels(): array
    {
        return [
            'list' => 'Chauffeurs',
            'one' => 'le chauffeur',
            'new' => 'Ajouter un chauffeur',
            'empty' => 'Aucun chauffeur pour le moment.',
        ];
    }

    protected function fields(): array
    {
        return [
            'nom' => ['label' => 'Nom complet', 'type' => 'text', 'max' => 150],
            'telephone' => ['label' => 'Téléphone', 'type' => 'tel', 'max' => 30],
            'numero_permis' => ['label' => 'Numéro de permis', 'type' => 'text', 'max' => 50],
        ];
    }

    protected function nameSql(): string
    {
        return "nom";
    }

    protected function uppercaseFields(): array
    {
        return ['numero_permis'];
    }

    protected function validate(array $values, ?int $id): array
    {
        $digits = strlen((string) preg_replace('/\D/', '', $values['telephone']));
        if (preg_match('/^[0-9+(). -]+$/D', $values['telephone']) !== 1 || $digits < 5 || $digits > 15) {
            return ['telephone' => 'Saisissez un numéro de téléphone valide.'];
        }

        return [];
    }

    protected function duplicateError(): array
    {
        return ['numero_permis' => 'Ce numéro de permis existe déjà, peut-être dans la corbeille.'];
    }
}
