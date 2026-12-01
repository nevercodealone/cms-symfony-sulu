<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\SchemaGraphBuilder;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\PageBundle\Document\BasePageDocument;
use Sulu\Bundle\WebsiteBundle\Navigation\NavigationItem;
use Sulu\Bundle\WebsiteBundle\Navigation\NavigationMapperInterface;
use Sulu\Component\DocumentManager\DocumentManagerInterface;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;

/**
 * Unit tests for the JSON-LD @graph builder (config fixture:
 * SchemaGraphBuilderFixture.yaml, shape identical to config/nca_schema.yaml).
 */
class SchemaGraphBuilderTest extends TestCase
{
    private SchemaGraphBuilder $builder;

    private NavigationMapperInterface&MockObject $navigationMapper;

    private DocumentManagerInterface&MockObject $documentManager;

    protected function setUp(): void
    {
        $this->navigationMapper = $this->createMock(NavigationMapperInterface::class);
        $this->documentManager = $this->createMock(DocumentManagerInterface::class);

        $this->builder = new SchemaGraphBuilder(
            __DIR__ . '/SchemaGraphBuilderFixture.yaml',
            $this->navigationMapper,
            $this->documentManager,
            $this->createMock(RequestAnalyzerInterface::class),
        );
    }

    public function test_homepageBuildsOrganizationAndWebSite(): void
    {
        $graph = $this->builder->build('/de', [], [], 'uuid-home');

        self::assertNotNull($graph);
        self::assertSame('https://schema.org', $graph['@context']);
        self::assertCount(2, $graph['@graph']);

        $nodes = $this->nodesByType($graph);
        $organization = $nodes['Organization'];
        self::assertSame('https://nevercodealone.de/de#organization', $organization['@id']);
        self::assertSame('Never Code Alone', $organization['name']);
        self::assertSame('NCA', $organization['alternateName']);
        self::assertArrayNotHasKey('legalName', $organization);
        self::assertSame([
            'https://www.youtube.com/@NeverCodeAlone',
            'https://github.com/nevercodealone',
            'https://www.google.com/search?kgmid=/g/11cm6g80dx',
        ], $organization['sameAs']);
        self::assertSame('Calaisplatz 5', $organization['address']['streetAddress']);
        self::assertSame('47051', $organization['address']['postalCode']);
        self::assertSame('Duisburg', $organization['address']['addressLocality']);
        self::assertSame('DE', $organization['address']['addressCountry']);

        $founder = $organization['founder'];
        self::assertSame('Person', $founder['@type']);
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person', $founder['@id']);
        self::assertSame('Roland Golla', $founder['name']);
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla', $founder['url']);

        $website = $nodes['WebSite'];
        self::assertSame('Never Code Alone', $website['name']);
        self::assertSame('https://nevercodealone.de/de', $website['url']);
        self::assertSame('https://nevercodealone.de/de#organization', $website['publisher']['@id']);
    }

    public function test_profilePageBuildsProfilePageWithPerson(): void
    {
        $this->documentManager
            ->expects(self::once())
            ->method('find')
            ->with('uuid-roland', 'de')
            ->willReturn($this->documentMock(new DateTimeImmutable('2026-07-13T08:00:00+00:00'), new DateTimeImmutable('2017-03-01T08:00:00+00:00')));

        $graph = $this->builder->build(
            '/de/ueber-uns/nca-team/roland-golla',
            ['title' => 'Roland Golla'],
            [],
            'uuid-roland',
        );

        self::assertNotNull($graph);
        $nodes = $this->nodesByType($graph);
        self::assertCount(2, $graph['@graph']);
        self::assertArrayHasKey('ProfilePage', $nodes);
        self::assertArrayHasKey('Person', $nodes);

        $person = $nodes['Person'];
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person', $person['@id']);
        self::assertSame('Roland Golla', $person['name']);
        self::assertSame('Senior Developer, Senior AI Engineer und Senior QA Testing Engineer', $person['jobTitle']);
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla', $person['url']);
        self::assertSame(['https://www.linkedin.com/in/rolandgolla/', 'https://github.com/rogoit'], $person['sameAs']);

        $worksFor = $person['worksFor'];
        self::assertSame('Organization', $worksFor['@type']);
        self::assertSame('https://nevercodealone.de/de#organization', $worksFor['@id']);
        self::assertSame('Never Code Alone', $worksFor['name']);

        $profilePage = $nodes['ProfilePage'];
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#profile', $profilePage['@id']);
        self::assertSame($person['@id'], $profilePage['mainEntity']['@id']);
        self::assertSame('de-DE', $profilePage['inLanguage']);
        self::assertSame('2026-07-13T10:00:00+02:00', $profilePage['dateModified']);
    }

    public function test_articlePageBuildsArticleFaqAndBreadcrumb(): void
    {
        $this->documentManager
            ->method('find')
            ->willReturn($this->documentMock(new DateTimeImmutable('2025-01-08T23:00:00+00:00'), new DateTimeImmutable('2020-06-01T08:00:00+00:00')));
        $this->navigationMapper
            ->method('getBreadcrumb')
            ->willReturn([
                $this->breadcrumbItem('Startseite', '/'),
                $this->breadcrumbItem('Glossare', '/glossare'),
                $this->breadcrumbItem('PHP Glossar', '/glossare/php-glossar'),
            ]);

        $content = [
            'title' => 'PHPStan',
            'blocks' => [
                ['type' => 'hero', 'headline' => 'hero'],
                [
                    'type' => 'faq',
                    'faqs' => [
                        ['headline' => 'Was ist PHPStan?', 'subline' => 'Ein statisches Analyse-Werkzeug für PHP.'],
                        ['headline' => 'Was kostet PHPStan?', 'subline' => 'Die Open-Source-Version ist kostenlos.'],
                    ],
                ],
                [
                    'type' => 'faq',
                    'faqs' => [
                        ['headline' => 'Wie konfiguriere ich Level?', 'subline' => 'Über die phpstan.neon.'],
                    ],
                ],
            ],
        ];
        $extension = [
            'seo' => ['title' => 'PHPStan im PHP-Glossar'],
            'excerpt' => [
                'images' => [
                    ['url' => '/uploads/media/phpstan.jpg', 'formats' => ['1920x1080' => '/uploads/media/1920x1080/phpstan.jpg']],
                ],
            ],
        ];

        $graph = $this->builder->build('/de/glossare/php-glossar/phpstan', $content, $extension, 'uuid-phpstan');

        self::assertNotNull($graph);
        $nodes = $this->nodesByType($graph);
        self::assertArrayHasKey('Article', $nodes);
        self::assertArrayHasKey('BreadcrumbList', $nodes);
        self::assertArrayHasKey('FAQPage', $nodes);

        $article = $nodes['Article'];
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar/phpstan#article', $article['@id']);
        self::assertSame('PHPStan im PHP-Glossar', $article['headline'], 'seo title wins over content title');
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar/phpstan', $article['mainEntityOfPage']);
        self::assertSame('2020-06-01T10:00:00+02:00', $article['datePublished']);
        self::assertSame('2025-01-09T00:00:00+01:00', $article['dateModified']);
        self::assertSame('https://nevercodealone.de/uploads/media/1920x1080/phpstan.jpg', $article['image']);
        self::assertSame('https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person', $article['author']['@id']);
        self::assertSame('Roland Golla', $article['author']['name']);
        self::assertSame('https://nevercodealone.de/de#organization', $article['publisher']['@id']);
        self::assertSame('Never Code Alone', $article['publisher']['name']);

        $breadcrumb = $nodes['BreadcrumbList'];
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar/phpstan#breadcrumb', $breadcrumb['@id']);
        self::assertSame([
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Glossare',
                'item' => 'https://nevercodealone.de/de/glossare',
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => 'PHP Glossar',
            ],
        ], $breadcrumb['itemListElement']);

        $faq = $nodes['FAQPage'];
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar/phpstan#faq', $faq['@id']);
        self::assertSame([
            [
                '@type' => 'Question',
                'name' => 'Was ist PHPStan?',
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Ein statisches Analyse-Werkzeug für PHP.'],
            ],
            [
                '@type' => 'Question',
                'name' => 'Was kostet PHPStan?',
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Die Open-Source-Version ist kostenlos.'],
            ],
            [
                '@type' => 'Question',
                'name' => 'Wie konfiguriere ich Level?',
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Über die phpstan.neon.'],
            ],
        ], $faq['mainEntity'], 'FAQ mapping must stay identical to the legacy template');
    }

    public function test_errorPagesWithoutUuidGetNoGraph(): void
    {
        self::assertNull($this->builder->build('/de/gibts-nicht', [], [], null));
    }

    public function test_noDanglingIdsInAnyGraphType(): void
    {
        $graphs = [
            $this->builder->build('/de', [], [], 'uuid-home'),
            $this->builder->build('/de/ueber-uns/nca-team/roland-golla', ['title' => 'Roland Golla'], [], 'uuid-roland'),
            $this->builder->build('/de/glossare/php-glossar/phpstan', $this->faqContent(), [], 'uuid-phpstan'),
        ];

        foreach ($graphs as $graph) {
            self::assertNotNull($graph);
            self::assertSame([], $this->danglingIds($graph), 'every referenced @id must be defined in the same graph');
        }
    }

    public function test_personAndOrganizationSameAsAreDisjoint(): void
    {
        $home = $this->builder->build('/de', [], [], 'uuid-home');
        $profile = $this->builder->build('/de/ueber-uns/nca-team/roland-golla', ['title' => 'Roland Golla'], [], 'uuid-roland');

        self::assertNotNull($home);
        self::assertNotNull($profile);
        $organization = $this->nodesByType($home)['Organization'];
        $person = $this->nodesByType($profile)['Person'];

        self::assertSame([], array_intersect($organization['sameAs'], $person['sameAs']));
    }

    public function test_breadcrumbNeedsAtLeastTwoListItems(): void
    {
        $this->navigationMapper
            ->method('getBreadcrumb')
            ->willReturn([
                $this->breadcrumbItem('Startseite', '/'),
                $this->breadcrumbItem('Glossare', '/glossare'),
            ]);

        $graph = $this->builder->build('/de/glossare', ['title' => 'Glossare'], [], 'uuid-glossare');

        self::assertNotNull($graph);
        self::assertArrayNotHasKey('BreadcrumbList', $this->nodesByType($graph));
    }

    public function test_unknownTeamSlugFallsBackToThePageTitle(): void
    {
        $graph = $this->builder->build('/de/ueber-uns/nca-team/john-foo', ['title' => 'John Foo'], [], 'uuid-john');

        self::assertNotNull($graph);
        $nodes = $this->nodesByType($graph);
        self::assertArrayHasKey('ProfilePage', $nodes);
        self::assertSame('John Foo', $nodes['Person']['name']);
        self::assertArrayNotHasKey('jobTitle', $nodes['Person']);
        self::assertArrayNotHasKey('sameAs', $nodes['Person']);
    }

    /**
     * @return array<string, mixed>
     */
    private function faqContent(): array
    {
        return [
            'title' => 'FAQ Seite',
            'blocks' => [
                ['type' => 'faq', 'faqs' => [['headline' => 'Frage?', 'subline' => 'Antwort.']]],
            ],
        ];
    }

    /**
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

    private function documentMock(?DateTimeImmutable $changed = null, ?DateTimeImmutable $published = null): BasePageDocument&MockObject
    {
        $document = $this->createMock(BasePageDocument::class);
        $document->method('getChanged')->willReturn($changed);
        $document->method('getPublished')->willReturn($published);

        return $document;
    }

    private function breadcrumbItem(string $title, string $url): NavigationItem&MockObject
    {
        $item = $this->createMock(NavigationItem::class);
        $item->method('getTitle')->willReturn($title);
        $item->method('getUrl')->willReturn($url);

        return $item;
    }
}
