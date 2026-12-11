<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class TemplatesTest extends TestCase
{
    public function testEveryTemplateCompiles(): void
    {
        $root = dirname(__DIR__, 2) . '/app/views';
        $twig = new Environment(new FilesystemLoader($root));
        $files = array_merge(glob($root . '/*.twig') ?: [], glob($root . '/*/*.twig') ?: []);
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $twig->load(substr($file, strlen($root) + 1));
        }
    }

    public function testEveryRenderedTemplateExists(): void
    {
        $root = dirname(__DIR__, 2) . '/app';
        foreach (glob($root . '/Controller/*.php') ?: [] as $file) {
            preg_match_all("/render\\('([a-z_\\/]+)'/", (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $template) {
                $this->assertFileExists($root . '/views/' . $template . '.twig');
            }
        }
    }
}
