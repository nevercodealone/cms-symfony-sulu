<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Kernel;
use App\StructuredData\SchemaGraphBuilder;
use Sulu\Component\HttpKernel\SuluKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Functional test for the JSON-LD @graph rendered by
 * templates/partial/schema-graph.html.twig at the end of <body>
 * (App\StructuredData\SchemaGraphPageProvider + SchemaGraphBuilder,
 * entity data from config/nca_schema.yaml).
 *
 * Mirrors the Cypress structured data spec of the OpenSpec change
 * add-connected-schema-graph: one script per page, site wide nodes on every
 * page, one connected graph without dangling references, merged FAQPage and
 * ProfilePage nodes, page type entities, real umlauts, no prices.
 *
 * NOT included in CI pipeline - run manually:
 *   ddev exec vendor/bin/phpunit tests/Functional/SchemaGraphFunctionalTest.php
 *
 * @group functional-manual
 */
class SchemaGraphFunctionalTest extends KernelTestCase
{
    /**
     * One entry per page type (the Cypress fixture of the change, section 5).
     *
     * @return array<string, array{path: string, requiredTypes: list<string>, mainEntity: string|null}>
     */
    public static function providePages(): array
    {
        return [
            'home' => ['path' => '/de', 'requiredTypes' => ['Organization', 'WebSite', 'Person', 'WebPage'], 'mainEntity' => null],
            'profile roland' => ['path' => '/de/ueber-uns/nca-team/roland-golla', 'requiredTypes' => ['ProfilePage', 'Person'], 'mainEntity' => 'https://nevercodealone.de/#roland-golla'],
            'glossary term' => ['path' => '/de/glossare/php-glossar/phpstan', 'requiredTypes' => ['Article', 'DefinedTerm', 'DefinedTermSet', 'FAQPage'], 'mainEntity' => null],
            'glossary overview' => ['path' => '/de/glossare', 'requiredTypes' => ['DefinedTermSet'], 'mainEntity' => null],
            'consulting' => ['path' => '/de/php-consulting', 'requiredTypes' => ['Service', 'FAQPage'], 'mainEntity' => null],
            'training' => ['path' => '/de/php-training/cypress-io-workshop', 'requiredTypes' => ['Course', 'Person'], 'mainEntity' => null],
        ];
    }

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel(
            $options['environment'] ?? 'test',
            (bool) ($options['debug'] ?? true),
            SuluKernel::CONTEXT_WEBSITE,
        );
    }

    /**
     * @dataProvider providePages
     *
     * @param list<string> $requiredTypes
     */
    public function test_pageRendersOneConnectedSchemaGraph(string $path, array $requiredTypes, ?string $mainEntity): void
    {
        $html = $this->requestHtml($path);

        self::assertSame(1, substr_count($html, 'application/ld+json'), 'expected exactly one JSON-LD script per page');
        self::assertMatchesRegularExpression(
            '#<script type="application/ld\+json">.*</body>#s',
            $html,
            'the JSON-LD script is printed at the end of <body>',
        );

        $graph = $this->singleGraph($html);
        $nodes = [];
        $types = [];
        $ids = [];
        foreach ($graph['@graph'] as $node) {
            self::assertIsArray($node);
            self::assertArrayHasKey('@id', $node);
            self::assertArrayHasKey('@type', $node);
            $ids[] = $node['@id'];
            $nodes[$node['@id']] = $node;
            foreach ((array) $node['@type'] as $type) {
                $types[] = $type;
            }
        }

        self::assertCount(count($ids), array_unique($ids), 'unique @ids');

        foreach ($types as $id) {
            $fragment = explode('#', $id, 2)[1] ?? '';
            self::assertDoesNotMatchRegularExpression('/20\d\d/', $fragment);
        }

        // site wide nodes on every page
        foreach (['#organization', '#website', '#roland-golla'] as $fragment) {
            self::assertArrayHasKey('https://nevercodealone.de/' . $fragment, $nodes, "site wide node {$fragment} missing");
        }

        // no dangling references, one connected graph
        self::assertSame([], SchemaGraphBuilder::collectDanglingIds($graph));
        self::assertSame(1, $this->componentCount($graph['@graph']), 'no data islands');

        // the WebPage hub
        $webPageId = $this->canonicalOf($path) . '#webpage';
        self::assertArrayHasKey($webPageId, $nodes, 'WebPage hub node');
        $webPage = $nodes[$webPageId];
        self::assertSame(['@id' => 'https://nevercodealone.de/#website'], $webPage['isPartOf']);
        self::assertArrayHasKey('@id', $webPage['breadcrumb'], 'breadcrumb reference');
        self::assertSame('de-DE', $webPage['inLanguage']);
        if ($mainEntity !== null) {
            self::assertSame(['@id' => $mainEntity], $webPage['mainEntity']);
        }

        foreach ($requiredTypes as $type) {
            self::assertContains($type, $types, "type {$type}");
        }

        // FAQ and ProfilePage are merged into the WebPage node, never separate
        foreach ($nodes as $node) {
            if ($node['@id'] === $webPageId) {
                continue;
            }
            $nodeTypes = (array) $node['@type'];
            self::assertNotContains('FAQPage', $nodeTypes, 'no separate FAQPage node');
            self::assertNotContains('ProfilePage', $nodeTypes, 'no separate ProfilePage node');
        }

        // no prices in structured data
        foreach ($nodes as $node) {
            self::assertArrayNotHasKey('offers', $node);
            self::assertArrayNotHasKey('price', $node);
            self::assertArrayNotHasKey('priceSpecification', $node);
        }
    }

    public function test_homePageAboutPointsToTheOrganization(): void
    {
        $graph = $this->pageGraph('/de');
        $webPage = $this->webPageNode($graph, '/de');

        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $webPage['about']);
        self::assertArrayNotHasKey('mainEntity', $webPage);
    }

    public function test_profilePageFollowsThePersonContract(): void
    {
        $graph = $this->pageGraph('/de/ueber-uns/nca-team/roland-golla');

        $webPage = $this->webPageNode($graph, '/de/ueber-uns/nca-team/roland-golla');
        self::assertContains('ProfilePage', (array) $webPage['@type']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $webPage['mainEntity']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $webPage['about']);

        $person = $this->node($graph, 'https://nevercodealone.de/#roland-golla');
        self::assertSame('Roland Golla', $person['name']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $person['worksFor']);
        self::assertNotCount(0, $person['sameAs'] ?? []);
        self::assertContains('https://rolandgolla.de/', $person['sameAs']);

        // founder roles and Cypress Ambassador (OpenSpec add-founder-expertise-schema)
        self::assertSame('Founder', $person['jobTitle']);
        self::assertSame(
            ['Software Developer', 'AI Engineer', 'QA Engineer (Test Automation)', 'Keynote Speaker'],
            array_column($person['hasOccupation'], 'name'),
        );
        self::assertSame('ProgramMembership', $person['memberOf']['@type']);
        self::assertSame('Cypress Ambassador Program', $person['memberOf']['programName']);
        self::assertSame('BlogPosting', $person['subjectOf']['@type']);
        self::assertCount(15, $person['knowsAbout']);

        $organization = $this->node($graph, 'https://nevercodealone.de/#organization');
        self::assertArrayNotHasKey('memberOf', $organization);
        self::assertSame('NCA', $organization['alternateName']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $organization['founder']);
        self::assertSame('Calaisplatz 5', $organization['address']['streetAddress']);
        self::assertNotCount(0, $organization['sameAs'] ?? []);

        // FAQ questions on profile pages go to hasPart, mainEntity stays the
        // Person (never the questions)
        if (isset($webPage['hasPart'])) {
            self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $webPage['mainEntity']);
        }
    }

    public function test_glossaryTermPageFollowsTheArticleDefinedTermContract(): void
    {
        $path = '/de/glossare/php-glossar/phpstan';
        $canonical = $this->canonicalOf($path);
        $graph = $this->pageGraph($path);

        $article = $this->node($graph, $canonical . '#article');
        self::assertNotSame('', (string) $article['headline']);
        self::assertSame(['@id' => $canonical . '#webpage'], $article['isPartOf']);
        self::assertSame(['@id' => $canonical . '#webpage'], $article['mainEntityOfPage']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $article['author']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $article['publisher']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', (string) $article['datePublished']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', (string) $article['dateModified']);

        $term = $this->node($graph, $canonical . '#term');
        self::assertNotSame('', (string) $term['name']);
        self::assertSame(
            ['@id' => 'https://nevercodealone.de/de/glossare/php-glossar#termset'],
            $term['inDefinedTermSet'],
        );

        $termSet = $this->node($graph, 'https://nevercodealone.de/de/glossare/php-glossar#termset');
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar', $termSet['url']);

        $webPage = $this->webPageNode($graph, $path);
        self::assertSame(['@id' => $canonical . '#term'], $webPage['about']);
        self::assertContains('FAQPage', (array) $webPage['@type'], 'the page has faq blocks - merged into the WebPage node');
        self::assertNotCount(0, $webPage['mainEntity'], 'the questions must survive the merge');
    }

    public function test_consultingPageFollowsTheServiceContract(): void
    {
        $path = '/de/php-consulting';
        $canonical = $this->canonicalOf($path);
        $graph = $this->pageGraph($path);

        $service = $this->node($graph, $canonical . '#service');
        self::assertSame('Service', $service['@type']);
        self::assertNotSame('', (string) $service['serviceType']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $service['provider']);
        self::assertSame('DE', $service['areaServed']);
        self::assertArrayNotHasKey('offers', $service, 'no prices in structured data');

        $webPage = $this->webPageNode($graph, $path);
        self::assertSame(['@id' => $canonical . '#service'], $webPage['about']);
    }

    public function test_trainingPageFollowsTheCourseContract(): void
    {
        $path = '/de/php-training/cypress-io-workshop';
        $canonical = $this->canonicalOf($path);
        $graph = $this->pageGraph($path);

        $course = $this->node($graph, $canonical . '#course');
        self::assertSame('Course', $course['@type']);
        self::assertNotSame('', (string) $course['name']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $course['provider']);
        self::assertContains(['@id' => 'https://nevercodealone.de/#roland-golla'], $course['instructor'], 'trainer c7 maps to Roland Golla');
        self::assertSame('de-DE', $course['inLanguage']);
        self::assertArrayNotHasKey('offers', $course, 'no prices in structured data');

        $webPage = $this->webPageNode($graph, $path);
        self::assertSame(['@id' => $canonical . '#course'], $webPage['about']);
    }

    public function test_errorPageGetsNoJsonLd(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/de/not-existing-page-xyz', 'GET'));

        self::assertSame(404, $response->getStatusCode());

        self::assertSame(0, substr_count((string) $response->getContent(), 'application/ld+json'));
    }

    /**
     * @return array<string, mixed>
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
        $matched = (bool) preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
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
     * @return array<string, mixed>
     */
    private function webPageNode(array $graph, string $path): array
    {
        return $this->node($graph, $this->canonicalOf($path) . '#webpage');
    }

    /**
     * @param array<string, mixed> $graph
     *
     * @return array<string, mixed>
     */
    private function node(array $graph, string $id): array
    {
        foreach ($graph['@graph'] as $node) {
            if (($node['@id'] ?? null) === $id) {
                return $node;
            }
        }

        self::fail("node {$id} not in the graph");
    }

    private function canonicalOf(string $path): string
    {
        return 'https://nevercodealone.de' . rtrim($path, '/');
    }

    /**
     * Union find over node ids, references count in both directions - the
     * same logic as the Cypress structured data spec.
     *
     * @param array<int, array<string, mixed>> $nodes
     */
    private function componentCount(array $nodes): int
    {
        /** @var array<string, string> $parent */
        $parent = [];
        $find = static function (string $x) use (&$parent, &$find): string {
            if (($parent[$x] ?? $x) === $x) {
                return $x;
            }

            return $find($parent[$x]);
        };
        $union = static function (string $a, string $b) use (&$parent, $find): void {
            $parent[$find($a)] = $find($b);
        };

        $collectRefs = static function (mixed $value) use (&$collectRefs): array {
            $refs = [];
            if (is_array($value)) {
                $keys = array_keys($value);
                if ($keys === ['@id']) {
                    $refs[] = $value['@id'];
                } else {
                    foreach ($value as $key => $child) {
                        if ($key === '@id') {
                            continue;
                        }
                        foreach ($collectRefs($child) as $ref) {
                            $refs[] = $ref;
                        }
                    }
                }
            }

            return $refs;
        };

        foreach ($nodes as $node) {
            if (is_string($node['@id'] ?? null)) {
                $parent[$node['@id']] = $node['@id'];
            }
        }
        foreach ($nodes as $node) {
            $id = $node['@id'] ?? null;
            if (!is_string($id)) {
                continue;
            }
            foreach ($collectRefs($node) as $ref) {
                if (isset($parent[$ref])) {
                    $union($id, $ref);
                }
            }
        }

        $roots = [];
        foreach (array_keys($parent) as $id) {
            $roots[$find($id)] = true;
        }

        return count($roots);
    }
}
