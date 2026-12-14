<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Auth;
use flight\database\SimplePdo;
use flight\Session;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class AdminNavigationTemplateTest extends TestCase
{
    /** @dataProvider navigationRoles */
    public function testAdminAssetsAndLinksFollowTheAuthenticatedRole(?int $userId, bool $manager, bool $admin): void
    {
        $root = dirname(__DIR__, 2);
        $db = new SimplePdo('sqlite::memory:');
        $db->exec((string) file_get_contents($root . '/schema.sql'));
        $db->exec((string) file_get_contents($root . '/seed.sql'));
        $session = new Session(['start_session' => false, 'test_mode' => true]);
        if ($userId !== null) {
            $session->set('auth_user_id', $userId);
        }
        $twig = new Environment(new FilesystemLoader($root . '/app/views'));
        $html = $twig->render('layout.twig', [
            'auth' => new Auth($db, $session), 'base_url' => '/taxi/', 'csp_nonce' => 'test-nonce',
        ]);
        $this->assertStringContainsString('href="#main-content">Aller au contenu', $html);
        if ($manager) {
            $this->assertStringContainsString('class="admin-app"', $html);
            $this->assertStringContainsString('assets/css/admin.css', $html);
            $this->assertStringContainsString('nonce="test-nonce" src="/taxi/assets/js/admin.js" defer', $html);
            $this->assertStringContainsString('href="/taxi/trajets"', $html);
            $this->assertStringContainsString('Navigation de gestion', $html);
        } else {
            $this->assertStringNotContainsString('assets/css/admin.css', $html);
            $this->assertStringNotContainsString('assets/js/admin.js', $html);
            $this->assertStringNotContainsString('admin-sidebar', $html);
        }
        foreach (['admin/comptes', 'admin/journal', 'admin/journal-comptes'] as $path) {
            if ($admin) {
                $this->assertStringContainsString('href="/taxi/' . $path . '"', $html);
            } else {
                $this->assertStringNotContainsString('href="/taxi/' . $path . '"', $html);
            }
        }
        if ($userId === 3) {
            $this->assertStringContainsString('href="/taxi/departs">Réserver', $html);
            $this->assertStringContainsString('href="/taxi/destinations">Destinations', $html);
        }
    }

    /** @return array<string, array{?int, bool, bool}> */
    public function navigationRoles(): array
    {
        return ['administrateur' => [1, true, true], 'gestionnaire' => [2, true, false],
            'utilisateur' => [3, false, false], 'visiteur' => [null, false, false]];
    }

    public function testBreadcrumbLinksAncestorsAndMarksCurrentPage(): void
    {
        $root = dirname(__DIR__, 2) . '/app/views';
        $twig = new Environment(new FilesystemLoader($root));
        $html = $twig->render('_breadcrumbs.twig', [
            'items' => [
                ['label' => 'Trajets', 'url' => '/trajets'],
                ['label' => 'Modifier <trajet>'],
            ],
        ]);

        $this->assertStringContainsString('<nav class="breadcrumbs" aria-label="Fil d’Ariane">', $html);
        $this->assertStringContainsString('<a href="/trajets">Trajets</a>', $html);
        $this->assertStringContainsString('<span aria-current="page">Modifier &lt;trajet&gt;</span>', $html);
    }
}
