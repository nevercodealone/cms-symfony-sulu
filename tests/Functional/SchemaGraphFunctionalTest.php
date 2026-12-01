<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Kernel;
use Sulu\Component\HttpKernel\SuluKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Functional test for the JSON-LD @graph rendered by
 * templates/partial/schema-graph.html.twig (App\Service\SchemaGraphBuilder,
 * entity data from config/nca_schema.yaml).
 *
 * Renders real pages through the website kernel against the real ddev
 * database. It replaces the two standalone JSON-LD scripts (FAQPage from
 * includes/tailwind/blocks.html.twig and BreadcrumbList from
 * includes/tailwind/breadcrumb.html.twig) with one graph per page.
 *
 * NOT included in CI pipeline - run manually:
 *   ddev exec vendor/bin/phpunit tests/Functional/SchemaGraphFunctionalTest.php
 *
 * @group functional-manual
 */
class SchemaGraphFunctionalTest extends KernelTestCase
{
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel(
            $options['environment'] ?? 'test',
            (bool) ($options['debug'] ?? true),
            SuluKernel::CONTEXT_WEBSITE,
        );
    }

    public function test_homepageRendersOneGraphWithOrganizationAndWebsite(): void
    {
        $graph = $this->pageGraph('/de');
        $nodes = $this->nodesByType($graph);

        self::assertArrayHasKey('Organization', $nodes);
        self::assertArrayHasKey('WebSite', $nodes);

        $organization = $nodes['Organization'];
        self::assertSame('https://nevercodealone.de/de#organization', $organization['@id']);
        self::assertSame('Never Code Alone', $organization['name']);
        self::assertArrayNotHasKey('legalName', $organization);
        self::assertNotCount(0, $organization['sameAs'] ?? []);

        $founder = $organization['founder'] ?? null;
        self::assertNotNull($founder, 'the founder must be an inline node, not a cross-page @id reference');
        self::assertSame('Person', $founder['@type']);
        self::assertSame('Roland Golla', $founder['name']);

        $website = $nodes['WebSite'];
        self::assertSame('Never Code Alone', $website['name']);
        self::assertSame('https://nevercodealone.de/de', $website['url']);
        self::assertSame($organization['@id'], $website['publisher']['@id']);
    }

    public function test_profilePageRendersProfilePageGraph(): void
    {
        $graph = $this->pageGraph('/de/ueber-uns/nca-team/roland-golla');
        $nodes = $this->nodesByType($graph);

        self::assertArrayHasKey('ProfilePage', $nodes);
        self::assertArrayHasKey('Person', $nodes);

        $person = $nodes['Person'];
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person', $person['@id']);
        self::assertSame('Roland Golla', $person['name']);
        self::assertNotCount(0, $person['sameAs'] ?? []);

        $profilePage = $nodes['ProfilePage'];
        self::assertSame($person['@id'], $profilePage['mainEntity']['@id']);

        $worksFor = $person['worksFor'] ?? null;
        self::assertNotNull($worksFor, 'worksFor must be an inline node, not a cross-page @id reference');
        self::assertSame('Organization', $worksFor['@type']);
        self::assertSame('Never Code Alone', $worksFor['name']);
    }

    public function test_personAndOrganizationSameAsAreDisjointOnTheLiveGraphs(): void
    {
        $organization = $this->nodesByType($this->pageGraph('/de'))['Organization'];
        $person = $this->nodesByType($this->pageGraph('/de/ueber-uns/nca-team/roland-golla'))['Person'];

        self::assertSame([], array_intersect($organization['sameAs'], $person['sameAs']));
    }

    public function test_glossaryPageRendersArticleFaqAndBreadcrumb(): void
    {
        $html = $this->requestHtml('/de/glossare/php-glossar/phpstan');
        $graph = $this->singleGraph($html);
        $nodes = $this->nodesByType($graph);

        self::assertArrayHasKey('Article', $nodes);
        self::assertArrayHasKey('FAQPage', $nodes);
        self::assertArrayHasKey('BreadcrumbList', $nodes);

        $article = $nodes['Article'];
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar/phpstan#article', $article['@id']);
        self::assertNotSame('', (string) $article['headline']);
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar/phpstan', $article['mainEntityOfPage']);
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person', $article['author']['@id']);
        self::assertSame('Roland Golla', $article['author']['name']);
        self::assertSame('https://nevercodealone.de/de#organization', $article['publisher']['@id']);
        self::assertSame('Never Code Alone', $article['publisher']['name']);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/',
            (string) ($article['datePublished'] ?? ''),
            'datePublished must be ISO 8601 with a timezone offset',
        );
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/',
            (string) ($article['dateModified'] ?? ''),
            'dateModified must be ISO 8601 with a timezone offset',
        );

        $faq = $nodes['FAQPage'];
        self::assertNotCount(0, $faq['mainEntity'], 'the glossary page has FAQ blocks - the questions must survive the migration');
        foreach ($faq['mainEntity'] as $question) {
            self::assertArrayHasKey('name', $question);
            self::assertArrayHasKey('acceptedAnswer', $question);
        }

        $breadcrumb = $nodes['BreadcrumbList'];
        self::assertGreaterThanOrEqual(2, count($breadcrumb['itemListElement']), 'Google requires at least two ListItems');
        $lastIndex = count($breadcrumb['itemListElement']) - 1;
        self::assertArrayNotHasKey('item', $breadcrumb['itemListElement'][$lastIndex]);
        foreach ($breadcrumb['itemListElement'] as $index => $listItem) {
            if ($index < $lastIndex) {
                self::assertStringStartsWith('https://nevercodealone.de/', (string) $listItem['item']);
            }
        }

        self::assertSame([], $this->danglingIds($graph));
    }

    /**
     * Exactly one JSON-LD script per page - the standalone FAQPage and
     * BreadcrumbList scripts are gone.
     */
    private function pageGraph(string $path): array
    {
        return $this->singleGraph($this->requestHtml($path));
    }

    /**
     * @return array<string, mixed>
     */
    private function singleGraph(string $html): array
    {
        self::assertSame(1, substr_count($html, 'application/ld+json'), 'expected exactly one JSON-LD script per page');

        $matched = (bool) preg_match('#<script type="application/ld\+json">\s*(\{.*?\})\s*</script>#s', $html, $matches);
        self::assertTrue($matched, 'the JSON-LD script must be extractable');

        $graph = json_decode((string) $matches[1], true);
        self::assertIsArray($graph, 'the JSON-LD script must contain valid JSON');
        self::assertSame('https://schema.org', $graph['@context']);
        self::assertArrayHasKey('@graph', $graph);

        return $graph;
    }

    private function requestHtml(string $path): string
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create($path, 'GET'));

        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getContent();
    }

    /**
     * @param array<string, mixed> $graph
     *
     * @return array<string, array<string, mixed>>
     */
    private function nodesByType(array $graph): array
    {
        $nodes = [];
        foreach ($graph['@graph'] as $node) {
            self::assertIsArray($node);
            self::assertArrayHasKey('@type', $node);
            $nodes[(string) $node['@type']] = $node;
        }

        return $nodes;
    }

    /**
     * Every "@id" that appears without a "@type" is a reference and must match
     * an @id defined by a node (with @type) in the same graph.
     *
     * @param array<string, mixed> $graph
     *
     * @return list<string>
     */
    private function danglingIds(array $graph): array
    {
        $definitions = [];
        $references = [];

        $walk = function (mixed $value) use (&$walk, &$definitions, &$references): void {
            if (!is_array($value)) {
                return;
            }

            $id = $value['@id'] ?? null;
            if (is_string($id)) {
                if (isset($value['@type'])) {
                    $definitions[$id] = true;
                } else {
                    $references[] = $id;
                }
            }

            foreach ($value as $child) {
                $walk($child);
            }
        };
        $walk($graph);

        $dangling = array_filter($references, static fn (string $id): bool => !isset($definitions[$id]));

        return array_values($dangling);
    }
}
