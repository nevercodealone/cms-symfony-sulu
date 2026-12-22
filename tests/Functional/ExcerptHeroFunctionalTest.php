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
 * Active hero of the excerpt-image block on the local rehearsal page
 * (openspec/changes/add-excerpt-hero-layout). Run after the page
 * glossare/nca-glossar-ki-in-cms-2026/sulu-cms-ai-features-php-entwickler-2026
 * was completed through the MCP and published locally.
 *
 * NOT included in CI pipeline - run manually:
 *   ddev exec vendor/bin/phpunit tests/Functional/ExcerptHeroFunctionalTest.php
 *
 * @group functional-manual
 */
class ExcerptHeroFunctionalTest extends KernelTestCase
{
    private const PAGE = '/de/glossare/nca-glossar-ki-in-cms-2026/sulu-cms-ai-features-php-entwickler-2026';

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel(
            $options['environment'] ?? 'test',
            (bool) ($options['debug'] ?? true),
            SuluKernel::CONTEXT_WEBSITE,
        );
    }

    public function testHeroHeadlineIsTheOnlyH1(): void
    {
        $xpath = $this->requestPage();

        // the hero headline is the only H1 of the page
        self::assertSame(1, $xpath->query('//h1')->length);
        $h1 = $xpath->query('//h1')->item(0);
        self::assertNotNull($h1);
        self::assertSame('AI CMS: Website pflegen ohne Backend', \trim((string) $h1->textContent));
        self::assertStringStartsWith('hero-heading', (string) $h1->getAttribute('id'));
        self::assertStringContainsString('font-display', (string) $h1->getAttribute('class'));

        // the former H1 of the first headline-paragraphs is an h2 now
        self::assertSame(
            1,
            $xpath->query('//h2[starts-with(@id, "01-")]')->length,
        );
    }

    public function testShowsExactlyThreeTrustPointsWithIcons(): void
    {
        $xpath = $this->requestPage();

        $list = $xpath->query('//*[@aria-label="Vertrauensmerkmale"]');
        self::assertSame(1, $list->length);
        $items = $xpath->query('//*[@aria-label="Vertrauensmerkmale"]/li');
        self::assertSame(3, $items->length);

        $labels = $xpath->query('//*[@aria-label="Vertrauensmerkmale"]/li/span[position() = 2]');
        self::assertSame(
            ['20+ Jahre', 'Echte Profis', 'Hosting in Deutschland'],
            \array_map(
                static fn ($span) => \trim((string) $span->textContent),
                \iterator_to_array($labels),
            ),
        );

        $icons = $xpath->query('//*[@aria-label="Vertrauensmerkmale"]//span[contains(@class, "material-symbols-outlined")]');
        self::assertSame(3, $icons->length);
        self::assertSame('verified', \trim((string) $icons->item(0)?->textContent));
        self::assertSame('terminal', \trim((string) $icons->item(1)?->textContent));
        self::assertSame('shield_lock', \trim((string) $icons->item(2)?->textContent));
    }

    public function testShowsEinsatzAndWarumWirWithRenderedLabels(): void
    {
        $xpath = $this->requestPage();

        $list = $xpath->evaluate('string(//*[@aria-label="Einsatz und Hintergrund"])');
        self::assertStringContainsString('Einsatz: Bestehende Websites 1:1 übernehmen und per Mail oder ChatGPT pflegen.', $list);
        self::assertStringContainsString('Warum wir: Über 20 Jahre Entwickler-Praxis — direkt ohne Agentur-Floskeln.', $list);
    }

    public function testShowsTwoButtonLinks(): void
    {
        $xpath = $this->requestPage();
        $hero = '//div[starts-with(@aria-labelledby, "hero-heading")]';
        // token-exact class matching: substring lookalikes must not count
        $has = static fn (string $token) => sprintf(
            'contains(concat(" ", normalize-space(@class), " "), " %s ")',
            $token,
        );

        // both buttons are the cta-outline component, the tracking
        // attributes tell them apart (add-excerpt-hero-event-tracking)
        $primary = $xpath->query($hero . '//a[@data-cta="Excerpt Hero" and starts-with(@data-cta-label, "primary: ") and ' . $has('cta-outline') . ']');
        self::assertSame(1, $primary->length);
        $first = $primary->item(0);
        self::assertNotSame('', (string) $first->getAttribute('href'));
        // the text span, not the whole anchor: the icon ligature would leak in
        self::assertSame(
            'Erstgespräch buchen',
            \trim((string) $first->getElementsByTagName('span')->item(0)->textContent),
        );

        $secondary = $xpath->query($hero . '//a[@data-cta="Excerpt Hero" and starts-with(@data-cta-label, "secondary: ") and ' . $has('cta-outline') . ']');
        self::assertSame(1, $secondary->length);
        $second = $secondary->item(0);
        self::assertSame(
            'Praxisbeispiel ansehen',
            \trim((string) $second->getElementsByTagName('span')->item(0)->textContent),
        );
    }

    public function testPictureUsesBothHeroFormats(): void
    {
        $xpath = $this->requestPage();
        $hero = '//div[starts-with(@aria-labelledby, "hero-heading")]';

        $source = $xpath->query($hero . '//picture/source[@media="(min-width: 1024px)"]');
        self::assertSame(1, $source->length);
        self::assertStringContainsString(
            '/uploads/media/excerpt-hero/',
            (string) $source->item(0)?->getAttribute('srcset'),
        );

        // the aspect ratio lives on the wrapper figure, the img fills it
        $figure = $xpath->query($hero . '//figure[contains(@class, "aspect-[2/1]")]');
        self::assertSame(1, $figure->length);
        self::assertStringContainsString('lg:aspect-[4/3]', (string) $figure->item(0)?->getAttribute('class'));
        self::assertStringContainsString('rounded-2xl', (string) $figure->item(0)?->getAttribute('class'));

        // libxml's HTML parser nests the img inside the source element
        $img = $xpath->query($hero . '//picture//img');
        self::assertSame(1, $img->length);
        self::assertStringContainsString(
            '/uploads/media/excerpt-hero-mobile/',
            (string) $img->item(0)?->getAttribute('src'),
        );
        self::assertStringContainsString('object-cover', (string) $img->item(0)?->getAttribute('class'));
        self::assertSame('h-full w-full object-cover object-center', \trim((string) $img->item(0)?->getAttribute('class')));
    }

    private function requestPage(): DOMXPath
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create(self::PAGE, 'GET', []));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . (string) $response->getContent());

        return new DOMXPath($document);
    }
}
