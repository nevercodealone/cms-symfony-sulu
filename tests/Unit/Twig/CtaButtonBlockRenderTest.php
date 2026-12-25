<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class CtaButtonBlockRenderTest extends TestCase
{
    public function test_onlyFilledFieldsAreRendered(): void
    {
        $twig = new Environment(
            new FilesystemLoader(\dirname(__DIR__, 3) . '/templates'),
            ['strict_variables' => true],
        );
        $twig->addGlobal('app', ['request' => Request::create('https://nevercodealone.de/de/vibe-coding')]);

        // the block as editors fill it: one button, no headline, no second button
        $html = $twig->render('includes/tailwind/blocks/cta-button.html.twig', [
            'content' => [
                'headline' => '',
                'description' => '',
                'text' => 'Kostenlose Erstberatung vereinbaren',
                'url' => '/de/vibe-coding/vibe-coding-consulting',
                'texttwo' => '',
                'urltwo' => '',
            ],
        ]);

        $this->assertSame(1, \substr_count($html, '<a '), 'Only the button with text and url is a link.');
        $this->assertStringContainsString('href="/de/vibe-coding/vibe-coding-consulting"', $html);
        $this->assertStringNotContainsString('href=""', $html);
        $this->assertStringNotContainsString('<h2', $html);
    }
}
