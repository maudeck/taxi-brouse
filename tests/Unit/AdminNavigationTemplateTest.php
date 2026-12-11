<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class AdminNavigationTemplateTest extends TestCase
{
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
