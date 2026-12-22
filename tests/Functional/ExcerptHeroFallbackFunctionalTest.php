<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use DOMDocument;
use DOMXPath;
use App\Kernel;
use Sulu\Component\HttpKernel\SuluKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Fallback of the excerpt-image block on a real published glossary page
 * (openspec/changes/add-excerpt-hero-layout): every page whose hero fields
 * are incomplete keeps the full width excerpt image, exactly one H1 and
 * no hero markup. This page has an excerpt image but no hero fields —
 * the sibling page sulu-cms-ai-features-php-entwickler-2026 is the active
 * hero demo (ExcerptHeroFunctionalTest) and must never show the fallback.
 *
 * NOT included in CI pipeline - run manually:
 *   ddev exec vendor/bin/phpunit tests/Functional/ExcerptHeroFallbackFunctionalTest.php
 *
 * @group functional-manual
 */
class ExcerptHeroFallbackFunctionalTest extends KernelTestCase
{
    private const PAGE = '/de/glossare/nca-glossar-ki-in-cms-2026/wordpress-ki-assistent';

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel(
            $options['environment'] ?? 'test',
            (bool) ($options['debug'] ?? true),
            SuluKernel::CONTEXT_WEBSITE,
        );
    }

    public function testPageShowsTheFullWidthExcerptImageAndNoHero(): void
    {
        $xpath = $this->requestPage(self::PAGE);

        // exactly one H1, from the first headline-paragraphs
        self::assertSame(1, $xpath->query('//h1')->length);

        // the fallback figure with the excerpt-full format
        self::assertSame(1, $xpath->query('//figure[@class="text-center"]/img[@class="h-auto w-full"]')->length);
        self::assertStringContainsString(
            '/uploads/media/excerpt-full/',
            (string) $xpath->evaluate('string(//figure[@class="text-center"]/img/@src)'),
        );

        // no hero markup at all
        self::assertSame(0, $xpath->query('//*[@aria-label="Vertrauensmerkmale"]')->length);
        self::assertSame(0, $xpath->query('//*[@aria-label="Einsatz und Hintergrund"]')->length);
        self::assertSame(0, $xpath->query('//*[starts-with(@id, "hero-heading")]')->length);
    }

    public function testFallbackKeepsTheImageCaption(): void
    {
        $xpath = $this->requestPage(self::PAGE);

        $caption = (string) $xpath->evaluate('string(//figure[@class="text-center"]/figcaption)');
        self::assertNotSame('', $caption);
    }

    private function requestPage(string $path): DOMXPath
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create($path, 'GET', []));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . (string) $response->getContent());

        return new DOMXPath($document);
    }
}
