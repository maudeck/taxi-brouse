<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\CustomerPagesController;
use flight\database\SimplePdo;
use flight\Engine;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CustomerPagesControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec(
            'CREATE TABLE trajets (
                id INTEGER PRIMARY KEY,
                ville_depart TEXT NOT NULL,
                ville_arrivee TEXT NOT NULL,
                deleted_at TEXT DEFAULT NULL
            );
            CREATE TABLE departs (
                id INTEGER PRIMARY KEY,
                trajet_id INTEGER NOT NULL,
                date_depart TEXT NOT NULL,
                prix_place_ariary INTEGER NOT NULL,
                statut TEXT NOT NULL,
                deleted_at TEXT DEFAULT NULL
            );
            INSERT INTO trajets (id, ville_depart, ville_arrivee) VALUES
                (1, "Antananarivo", "Antsirabe"),
                (2, "Antananarivo", "Fianarantsoa");
            INSERT INTO departs
                (id, trajet_id, date_depart, prix_place_ariary, statut) VALUES
                (1, 1, datetime("now", "+2 days"), 30000, "programme"),
                (2, 1, datetime("now", "+3 days"), 25000, "programme"),
                (3, 1, datetime("now", "-1 day"), 20000, "programme"),
                (4, 2, datetime("now", "+2 days"), 40000, "programme");
            UPDATE trajets SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2;'
        );
    }

    public function testDestinationsShowsOnlyActiveRoutesWithUpcomingDepartures(): void
    {
        $app = $this->app();
        $app->expects($this->once())
            ->method('render')
            ->with(
                'customer/destinations',
                $this->callback(static function (array $data): bool {
                    return count($data['destinations']) === 1
                        && $data['destinations'][0]['ville_arrivee'] === 'Antsirabe'
                        && (int) $data['destinations'][0]['prochains_departs'] === 2
                        && (int) $data['destinations'][0]['prix_minimum'] === 25000;
                })
            );

        $this->controller($app)->destinations();
    }

    public function testOffersRendersTheOffersPage(): void
    {
        $app = $this->app();
        $app->expects($this->once())
            ->method('render')
            ->with('customer/offers', []);

        $this->controller($app)->offers();
    }

    public function testHelpRendersTheHelpPage(): void
    {
        $app = $this->app();
        $app->expects($this->once())
            ->method('render')
            ->with('customer/help', []);

        $this->controller($app)->help();
    }

    /**
     * @return Engine&MockObject
     */
    private function app(): Engine
    {
        /** @var Engine&MockObject $app */
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();

        return $app;
    }

    private function controller(Engine $app): CustomerPagesController
    {
        return new CustomerPagesController($app, $this->db);
    }
}
