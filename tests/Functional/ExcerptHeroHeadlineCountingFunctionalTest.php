<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Kernel;
use DOMDocument;
use DOMXPath;
use Sulu\Component\HttpKernel\SuluKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Headline counting of the tailwind blocks with a complete excerpt hero
 * (openspec/changes/add-excerpt-hero-layout, design D4): the hero owns the
 * only H1 of the page and every following block headline counts up to an
 * H2 — whatever the block type and whatever its position in the block list.
 *
 * Runs against two local rehearsal pages created for this change
 * (bin/adminconsole app:headline-test-pages:create, local only):
 *   /de/headline-counting-hero-first  hero first, the 11 blocks after it
 *   /de/headline-counting-hero-last   the 11 blocks first, hero last —
 *     puts hero and image-with-flags at loopIndex 1 and 2 while a hero is
 *     active, the exact case their old loopIndex==1 heuristic got wrong.
 *
 * NOT included in CI pipeline - run manually:
 *   ddev exec vendor/bin/phpunit tests/Functional/ExcerptHeroHeadlineCountingFunctionalTest.php
 *
 * @group functional-manual
 */
class ExcerptHeroHeadlineCountingFunctionalTest extends KernelTestCase
{
    private const HERO_FIRST_PAGE = '/de/headline-counting-hero-first';
    private const HERO_LAST_PAGE = '/de/headline-counting-hero-last';

    /** Page without hero: the heroslider is the first block and keeps its h1 (status quo). */
    private const CONTROL_PAGE = '/de/nca-ki-tools/nca-ai-cms';

    /** Page without hero where the heroslider follows a text block: it counts up to h2. */
    private const PHP_UPDATE_PAGE = '/de/php-consulting/php-update';

    /** Headline of the excerpt-image block on each rehearsal page. */
    private const HERO_HEADLINES = [
        self::HERO_FIRST_PAGE => 'Zählung Excerpt Hero vorweg',
        self::HERO_LAST_PAGE => 'Zählung Excerpt Hero am Schluss',
    ];

    /** One unique headline per headline-bearing tailwind block type. */
    private const BLOCK_HEADLINES = [
        'Zählung Hero Block',
        'Zählung Bild mit Flaggen',
        'Zählung Liste',
        'Zählung Kudos',
        'Zählung Joboffer',
        'Zählung Liste mit Bildern',
        'Zählung Pricing',
        'Zählung Übersichtstabelle',
        'Zählung Heroslider',
        'Zählung Startpage',
        'Zählung Hero Default',
    ];

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel(
            $options['environment'] ?? 'test',
            (bool) ($options['debug'] ?? true),
            SuluKernel::CONTEXT_WEBSITE,
        );
    }

    public function testHeroFirstPageHasSingleH1AndAllBlockHeadlinesAsH2(): void
    {
        $this->assertSingleHeroH1AndAllBlocksAsH2(self::HERO_FIRST_PAGE);
    }

    public function testHeroLastPageHasSingleH1AndAllBlockHeadlinesAsH2(): void
    {
        $this->assertSingleHeroH1AndAllBlocksAsH2(self::HERO_LAST_PAGE);
    }

    public function testPageWithoutHeroKeepsTheBlockHeadlineAsH1(): void
    {
        $xpath = $this->requestPage(self::CONTROL_PAGE);

        // status quo by decision: no hero on this page, the heroslider is the
        // first block of the page and keeps its own h1
        self::assertSame(
            1,
            $xpath->query('//h1[contains(@class, "sm:text-6xl")][normalize-space(.) = "Ihre Website kopiert in ein CMS, das schnell und sicher ist"]')->length,
            'the heroslider headline of a page without hero must stay an h1',
        );
    }

    public function testHerosliderAfterATextBlockCountsUpToH2(): void
    {
        $xpath = $this->requestPage(self::PHP_UPDATE_PAGE);

        // the existing isFirstHeadline logic applies: the first text block is
        // the h1, the heroslider after it counts up to h2 (before this change
        // the page had two h1)
        self::assertSame(1, $xpath->query('//h1')->length, 'the first text block is the only h1');
        self::assertSame(
            1,
            $xpath->query('//h2[contains(@class, "sm:text-6xl")][normalize-space(.) = "Update auf PHP 8 durchführen lassen"]')->length,
            'the heroslider headline after a consumed first headline must be an h2',
        );
    }

    private function assertSingleHeroH1AndAllBlocksAsH2(string $page): void
    {
        $xpath = $this->requestPage($page);

        // the excerpt hero headline is the only h1, wherever the hero sits
        self::assertSame(1, $xpath->query('//h1')->length, \sprintf('exactly one h1 on %s', $page));
        $h1 = $xpath->query('//h1')->item(0);
        self::assertNotNull($h1);
        self::assertSame(self::HERO_HEADLINES[$page], \trim((string) $h1->textContent));
        self::assertStringStartsWith('hero-heading', (string) $h1->getAttribute('id'));

        // every headline-bearing block after the hero counts up to h2
        foreach (self::BLOCK_HEADLINES as $headline) {
            self::assertSame(
                1,
                $xpath->query(\sprintf('//h2[normalize-space(.) = "%s"]', $headline))->length,
                \sprintf('"%s" must render as h2 on %s', $headline, $page),
            );
            self::assertSame(
                0,
                $xpath->query(\sprintf('//h1[normalize-space(.) = "%s"]', $headline))->length,
                \sprintf('"%s" must never render as h1 on %s', $headline, $page),
            );
        }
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
