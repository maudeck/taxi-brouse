<?php

declare(strict_types=1);

namespace App\Controller;

use flight\database\SimplePdo;
use flight\Engine;

class CustomerPagesController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->db = $db;
    }

    public function destinations(): void
    {
        $destinations = $this->db->fetchAll(
            "SELECT t.ville_depart, t.ville_arrivee,
                    COUNT(DISTINCT d.id) AS prochains_departs,
                    MIN(d.prix_place_ariary) AS prix_minimum
             FROM trajets t
             INNER JOIN departs d ON d.trajet_id = t.id
             WHERE t.deleted_at IS NULL
               AND d.deleted_at IS NULL
               AND d.statut = 'programme'
               AND d.date_depart >= CURRENT_TIMESTAMP
             GROUP BY t.id
             ORDER BY t.ville_depart ASC, t.ville_arrivee ASC"
        );

        $this->app->render('customer/destinations', [
            'destinations' => $destinations,
        ]);
    }

    public function offers(): void
    {
        $this->app->render('customer/offers', []);
    }

    public function help(): void
    {
        $this->app->render('customer/help', []);
    }
}
