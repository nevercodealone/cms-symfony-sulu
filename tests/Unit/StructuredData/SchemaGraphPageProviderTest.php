<?php

declare(strict_types=1);

namespace App\Tests\Unit\StructuredData;

use App\StructuredData\PageFacts;
use App\StructuredData\PageFactsProviderInterface;
use App\StructuredData\SchemaGraphBuilder;
use App\StructuredData\SchemaGraphPageProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Unit tests for the page provider that registers the JSON-LD nodes of the
 * current page (App\StructuredData\SchemaGraphPageProvider). Entity data
 * from SchemaGraphProviderFixture.yaml (shape identical to
 * config/nca_schema.yaml), Sulu dependencies mocked.
 */
class SchemaGraphPageProviderTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/SchemaGraphProviderFixture.yaml';

    private SchemaGraphBuilder $builder;

    private RequestStack $requestStack;

    private PageFactsProviderInterface&MockObject $pageFacts;

    private SchemaGraphPageProvider $provider;

    protected function setUp(): void
    {
        $this->builder = new SchemaGraphBuilder();
        $this->requestStack = new RequestStack();
        $this->pageFacts = $this->createMock(PageFactsProviderInterface::class);

        $this->provider = new SchemaGraphPageProvider(
            self::FIXTURE,
            $this->pageFacts,
            $this->builder,
            $this->requestStack,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function render(string $path, ?string $uuid = 'page-uuid', array $content = [], array $extension = []): array
    {
        $this->requestStack->push(Request::create($path));

        $json = $this->provider->renderGraph($content, $extension, $uuid);
        self::assertIsString($json);

        $data = json_decode($json, true);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function nodesById(array $graph): array
    {
        $nodes = [];
        foreach ($graph['@graph'] as $node) {
            $nodes[$node['@id']] = $node;
        }

        return $nodes;
    }

    private function pageFacts(string $title, string $url, ?int $authorId = 1): PageFacts
    {
        return new PageFacts(
            $title,
            $url,
            $authorId,
            new \DateTimeImmutable('2026-01-02T03:04:05+01:00'),
            new \DateTimeImmutable('2026-02-03T04:05:06+01:00'),
        );
    }

    public function test_errorPagesAndCustomRoutesGetNoGraph(): void
    {
        $this->requestStack->push(Request::create('/de/404'));

        self::assertNull($this->provider->renderGraph([], [], null));
    }

    public function test_everyPageContainsTheSiteWideNodes(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);
        $graph = $this->render('/de/some-page');

        $nodes = $this->nodesById($graph);

        self::assertArrayHasKey('https://nevercodealone.de/#organization', $nodes);
        self::assertArrayHasKey('https://nevercodealone.de/#website', $nodes);
        self::assertArrayHasKey('https://nevercodealone.de/#roland-golla', $nodes);

        $organization = $nodes['https://nevercodealone.de/#organization'];
        self::assertSame('Never Code Alone', $organization['name']);
        self::assertSame('NCA', $organization['alternateName']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $organization['founder']);
        self::assertSame('Calaisplatz 5', $organization['address']['streetAddress']);
        self::assertSame('DE', $organization['address']['addressCountry']);
        self::assertSame(['https://github.com/nevercodealone'], $organization['sameAs']);
        self::assertSame('https://nevercodealone.de/#logo', $organization['logo']['@id']);

        $website = $nodes['https://nevercodealone.de/#website'];
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $website['publisher']);
        self::assertSame('de-DE', $website['inLanguage']);
        self::assertSame('NCA', $website['alternateName']);

        $person = $nodes['https://nevercodealone.de/#roland-golla'];
        self::assertSame('Roland Golla', $person['name']);
        self::assertSame('Founder', $person['jobTitle']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $person['worksFor']);
        self::assertSame(['https://rolandgolla.de/'], $person['sameAs']);

        self::assertSame([], SchemaGraphBuilder::collectDanglingIds($graph));
    }

    public function test_founderCarriesOccupationsAmbassadorMembershipAndSpotlight(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);
        $nodes = $this->nodesById($this->render('/de/some-page'));

        $person = $nodes['https://nevercodealone.de/#roland-golla'];

        self::assertSame([
            ['@type' => 'Occupation', 'name' => 'Software Developer'],
            ['@type' => 'Occupation', 'name' => 'Keynote Speaker'],
        ], $person['hasOccupation']);

        self::assertSame([
            '@type' => 'ProgramMembership',
            'programName' => 'Cypress Ambassador Program',
            'url' => 'https://www.cypress.io/ambassadors',
            'hostingOrganization' => [
                '@type' => 'Organization',
                'name' => 'Cypress.io',
                'url' => 'https://www.cypress.io',
            ],
        ], $person['memberOf']);

        self::assertSame([
            '@type' => 'BlogPosting',
            'headline' => 'Cypress Ambassador Spotlight: Roland Golla',
            'url' => 'https://www.cypress.io/blog/cypress-ambassador-spotlight-roland-golla',
            'datePublished' => '2026-12-10',
        ], $person['subjectOf']);

        // a map with sameAs becomes a Thing, a plain string stays a string
        self::assertSame([
            ['@type' => 'Thing', 'name' => 'PHP', 'sameAs' => 'https://www.wikidata.org/wiki/Q59'],
            'Symfony',
        ], $person['knowsAbout']);
    }

    public function test_ambassadorMembershipIsOnlyOnThePerson(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);
        $this->pageFacts->method('find')->willReturn(null);
        $nodes = $this->nodesById($this->render('/de/ueber-uns/nca-team/alexander-keil'));

        $organization = $nodes['https://nevercodealone.de/#organization'];
        self::assertArrayNotHasKey('memberOf', $organization);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $organization['founder']);
        self::assertStringNotContainsString('Ambassador', (string) json_encode($organization));

        // team members without the new config keys get none of the properties
        $colleague = $nodes['https://nevercodealone.de/#alexander-keil'];
        foreach (['hasOccupation', 'memberOf', 'subjectOf', 'knowsAbout'] as $property) {
            self::assertArrayNotHasKey($property, $colleague);
        }
    }

    public function test_genericPageGetsWebPageHubWithoutAbout(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([
            ['title' => 'Startseite', 'url' => '/'],
            ['title' => 'Leistungen', 'url' => '/leistungen'],
        ]);

        $graph = $this->render('/de/leistungen', content: ['title' => 'Leistungen'], extension: [
            'seo' => ['title' => 'SEO Titel', 'description' => 'SEO Beschreibung'],
        ]);

        $nodes = $this->nodesById($graph);
        $webPage = $nodes['https://nevercodealone.de/de/leistungen#webpage'];

        self::assertSame('WebPage', $webPage['@type']);
        self::assertSame('https://nevercodealone.de/de/leistungen', $webPage['url']);
        self::assertSame('SEO Titel', $webPage['name']);
        self::assertSame('SEO Beschreibung', $webPage['description']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#website'], $webPage['isPartOf']);
        self::assertSame(['@id' => 'https://nevercodealone.de/de/leistungen#breadcrumb'], $webPage['breadcrumb']);
        self::assertSame('de-DE', $webPage['inLanguage']);
        self::assertArrayNotHasKey('about', $webPage, 'generic pages omit about');

        $breadcrumb = $nodes['https://nevercodealone.de/de/leistungen#breadcrumb'];
        self::assertSame('Startseite', $breadcrumb['itemListElement'][0]['name']);
        self::assertSame('https://nevercodealone.de/', $breadcrumb['itemListElement'][0]['item']);
        self::assertSame('Leistungen', $breadcrumb['itemListElement'][1]['name']);
        self::assertArrayNotHasKey('item', $breadcrumb['itemListElement'][1], 'last item without item URL');
    }

    public function test_homePageAboutPointsToTheOrganization(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([['title' => 'Home', 'url' => '/de']]);

        $graph = $this->render('/de');

        $webPage = $this->nodesById($graph)['https://nevercodealone.de/de#webpage'];

        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $webPage['about']);
        self::assertSame(
            'https://nevercodealone.de/',
            $this->nodesById($graph)['https://nevercodealone.de/de#breadcrumb']['itemListElement'][0]['item'],
            'the homepage breadcrumb is a single Startseite item pointing to the site root',
        );
    }

    public function test_faqMergePutsQuestionsIntoMainEntityOfTheWebPage(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);
        $this->requestStack->push(Request::create('/de/faq-page'));

        $this->provider->registerFaq([
            ['headline' => 'Frage 1?', 'subline' => 'Antwort 1.'],
            ['headline' => 'Frage 2?', 'subline' => 'Antwort 2.'],
        ]);
        $this->provider->registerFaq([
            ['headline' => 'Frage 3?', 'subline' => 'Antwort 3.'],
        ]);

        $json = $this->provider->renderGraph(['title' => 'FAQ Seite'], [], 'uuid');
        self::assertIsString($json);
        $graph = json_decode($json, true);

        $webPage = $this->nodesById($graph)['https://nevercodealone.de/de/faq-page#webpage'];
        self::assertEqualsCanonicalizing(['WebPage', 'FAQPage'], (array) $webPage['@type']);
        self::assertCount(3, $webPage['mainEntity'], 'questions of multiple faq blocks are appended');
        self::assertSame('Frage 1?', $webPage['mainEntity'][0]['name']);
        self::assertSame('Antwort 1.', $webPage['mainEntity'][0]['acceptedAnswer']['text']);

        self::assertArrayNotHasKey('FAQPage', $this->nodesById($graph), 'no separate FAQPage node exists');
        self::assertSame([], SchemaGraphBuilder::collectDanglingIds($graph));
    }

    public function test_faqMergeUsesHasPartOnProfilePages(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);
        $this->requestStack->push(Request::create('/de/ueber-uns/nca-team/roland-golla'));

        $this->provider->registerFaq([['headline' => 'Wer?', 'subline' => 'Roland.']]);

        $json = $this->provider->renderGraph(['title' => 'Roland Golla'], [], 'uuid');
        self::assertIsString($json);
        $graph = json_decode($json, true);

        $webPage = $this->nodesById($graph)['https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#webpage'];
        self::assertContains('ProfilePage', (array) $webPage['@type']);
        self::assertContains('FAQPage', (array) $webPage['@type']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $webPage['mainEntity'], 'mainEntity belongs to the Person');
        self::assertSame('Wer?', $webPage['hasPart'][0]['name'], 'the FAQ questions go to hasPart');
    }

    public function test_profilePageTypesTheWebPageAsProfilePageWithMainEntity(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([['title' => 'Team', 'url' => '/ueber-uns/nca-team']]);
        $facts = $this->pageFacts('Vibe Coding Consulting', '/vibe-coding/vibe-coding-consulting');
        $this->pageFacts->method('find')->willReturn($facts);
        $this->pageFacts->method('findByUrl')->willReturn($facts);

        $graph = $this->render('/de/ueber-uns/nca-team/roland-golla', content: [
            'title' => 'Roland Golla',
            'blocks' => [
                ['type' => 'page-teaser', 'page' => 'teaser-uuid'],
                ['type' => 'headline-paragraphs'],
            ],
        ]);

        $nodes = $this->nodesById($graph);
        $webPage = $nodes['https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#webpage'];

        self::assertSame('ProfilePage', $webPage['@type']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $webPage['mainEntity']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $webPage['about']);

        // article teasers as minimal nodes with the @id of their own page
        $teaser = $nodes['https://nevercodealone.de/de/vibe-coding/vibe-coding-consulting#article'];
        self::assertSame('Article', $teaser['@type']);
        self::assertSame('Vibe Coding Consulting', $teaser['headline']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $teaser['author']);
    }

    public function test_glossaryTermPageEmitsArticleDefinedTermAndParentTermSet(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([
            ['title' => 'Home', 'url' => '/de'],
            ['title' => 'Glossare', 'url' => '/glossare'],
            ['title' => 'PHP Glossar', 'url' => '/glossare/php-glossar'],
            ['title' => 'PHPStan', 'url' => '/glossare/php-glossar/phpstan'],
        ]);
        $facts = $this->pageFacts('PHPStan', '/glossare/php-glossar/phpstan');
        $this->pageFacts->method('find')->willReturn($facts);
        $this->pageFacts->method('findByUrl')->willReturn($facts);

        $graph = $this->render('/de/glossare/php-glossar/phpstan', content: [
            'title' => 'PHPStan 2.3 findet Fehler in eurem PHP Code',
            'blocks' => [
                ['type' => 'headline-paragraphs', 'items' => [
                    ['description' => '<p>PHPStan ist ein statisches Analysewerkzeug. Es findet Typfehler ohne Ausführung. Weitere Sätze folgen hier. Noch einer.</p>'],
                ]],
            ],
        ], extension: [
            'seo' => ['description' => 'SEO Beschreibung'],
            'excerpt' => ['title' => 'PHPStan'],
        ]);

        $nodes = $this->nodesById($graph);

        $article = $nodes['https://nevercodealone.de/de/glossare/php-glossar/phpstan#article'];
        self::assertSame('PHPStan 2.3 findet Fehler in eurem PHP Code', $article['headline']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#roland-golla'], $article['author']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $article['publisher']);
        self::assertSame(['@id' => 'https://nevercodealone.de/de/glossare/php-glossar/phpstan#webpage'], $article['mainEntityOfPage']);
        self::assertSame('2026-01-02T03:04:05+01:00', $article['datePublished'], 'datePublished = Sulu created');
        self::assertSame('2026-02-03T04:05:06+01:00', $article['dateModified']);

        $term = $nodes['https://nevercodealone.de/de/glossare/php-glossar/phpstan#term'];
        self::assertSame('PHPStan', $term['name'], 'the term name comes from the excerpt title');
        self::assertSame(
            'PHPStan ist ein statisches Analysewerkzeug. Es findet Typfehler ohne Ausführung.',
            $term['description'],
            'first two sentences of the definition block, plain text',
        );
        self::assertSame(['@id' => 'https://nevercodealone.de/de/glossare/php-glossar#termset'], $term['inDefinedTermSet']);

        $termSet = $nodes['https://nevercodealone.de/de/glossare/php-glossar#termset'];
        self::assertSame('DefinedTermSet', $termSet['@type']);
        self::assertSame('PHP Glossar', $termSet['name']);
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar', $termSet['url']);

        $webPage = $nodes['https://nevercodealone.de/de/glossare/php-glossar/phpstan#webpage'];
        self::assertSame(['@id' => 'https://nevercodealone.de/de/glossare/php-glossar/phpstan#term'], $webPage['about']);

        self::assertSame([], SchemaGraphBuilder::collectDanglingIds($graph));
    }

    public function test_glossaryOverviewPageEmitsTermSet(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([
            ['title' => 'Home', 'url' => '/de'],
            ['title' => 'Glossare', 'url' => '/glossare'],
        ]);

        $graph = $this->render('/de/glossare/php-glossar', content: ['title' => 'PHP Glossar']);

        $nodes = $this->nodesById($graph);
        $termSet = $nodes['https://nevercodealone.de/de/glossare/php-glossar#termset'];

        self::assertSame('DefinedTermSet', $termSet['@type']);
        self::assertSame('PHP Glossar', $termSet['name']);
        self::assertSame('https://nevercodealone.de/de/glossare/php-glossar', $termSet['url']);
        self::assertSame(['@id' => 'https://nevercodealone.de/de/glossare/php-glossar#termset'], $nodes['https://nevercodealone.de/de/glossare/php-glossar#webpage']['about']);
    }

    public function test_consultingPagesEmitServiceWithProviderAndWithoutPrices(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);

        $graph = $this->render('/de/php-consulting', content: ['title' => 'PHP Consulting'], extension: [
            'seo' => ['description' => 'PHP Consulting Beschreibung'],
        ]);

        $nodes = $this->nodesById($graph);
        $service = $nodes['https://nevercodealone.de/de/php-consulting#service'];

        self::assertSame('Service', $service['@type']);
        self::assertSame('PHP Consulting', $service['serviceType']);
        self::assertSame('PHP Consulting Beschreibung', $service['description']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $service['provider']);
        self::assertSame('DE', $service['areaServed']);
        self::assertArrayNotHasKey('offers', $service);

        $webPage = $nodes['https://nevercodealone.de/de/php-consulting#webpage'];
        self::assertSame(['@id' => 'https://nevercodealone.de/de/php-consulting#service'], $webPage['about']);
    }

    public function test_courseRegistrationBuildsInstructorsFromTheContactMapping(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);
        $this->requestStack->push(Request::create('/de/php-training/workshop'));

        $this->provider->registerCourse(
            ['title' => 'Workshop', 'trainerItems' => [
                ['id' => 7, 'fullName' => 'Roland Golla'],
                ['id' => 1, 'fullName' => 'Roland Golla'],
                ['id' => 41, 'fullName' => 'Benjamin Klein'],
                ['id' => 24, 'fullName' => 'Patrick Schnell'],
            ]],
            ['excerpt' => ['description' => 'Workshop Beschreibung']],
        );

        $json = $this->provider->renderGraph(['title' => 'Workshop'], [], 'uuid');
        self::assertIsString($json);
        $graph = json_decode($json, true);
        $nodes = $this->nodesById($graph);

        $course = $nodes['https://nevercodealone.de/de/php-training/workshop#course'];
        self::assertSame('Course', $course['@type']);
        self::assertSame('Workshop Beschreibung', $course['description']);
        self::assertSame(['@id' => 'https://nevercodealone.de/#organization'], $course['provider']);
        self::assertSame('de-DE', $course['inLanguage']);
        self::assertSame([
            ['@id' => 'https://nevercodealone.de/#roland-golla'],
            ['@id' => 'https://nevercodealone.de/#benjamin-klein'],
            ['@id' => 'https://nevercodealone.de/#patrick-schnell'],
        ], $course['instructor'], 'c7 and c1 map to the same person, contact ids map via config');

        // Benjamin is registered (page references him), Patrick via name slug
        self::assertSame('Benjamin Klein', $nodes['https://nevercodealone.de/#benjamin-klein']['name']);
        self::assertSame('Patrick Schnell', $nodes['https://nevercodealone.de/#patrick-schnell']['name']);
        self::assertSame(
            ['@id' => 'https://nevercodealone.de/#organization'],
            $nodes['https://nevercodealone.de/#patrick-schnell']['worksFor'],
        );
        self::assertArrayNotHasKey('url', $nodes['https://nevercodealone.de/#patrick-schnell'], 'no profile URL for unknown contacts');

        $webPage = $nodes['https://nevercodealone.de/de/php-training/workshop#webpage'];
        self::assertSame(['@id' => 'https://nevercodealone.de/de/php-training/workshop#course'], $webPage['about']);

        self::assertArrayNotHasKey('offers', $course);
        self::assertSame([], SchemaGraphBuilder::collectDanglingIds($graph));
    }

    public function test_newRequestsResetTheCollectedNodes(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([
            ['title' => 'Startseite', 'url' => '/de'],
        ]);

        $first = $this->render('/de/faq-page');
        self::assertCount(5, $first['@graph']);

        $second = $this->render('/de/other-page');
        self::assertCount(5, $second['@graph'], 'no nodes leak from the previous request');

        $this->requestStack->push(Request::create('/de/faq-page'));
        $json = $this->provider->renderGraph([], [], 'uuid');
        self::assertIsString($json);
        $graph = json_decode($json, true);
        self::assertCount(5, $graph['@graph']);
        $webPage = $this->nodesById($graph)['https://nevercodealone.de/de/faq-page#webpage'];
        self::assertSame('WebPage', $webPage['@type'], 'FAQ state is not kept for a new request');
        self::assertArrayNotHasKey('mainEntity', $webPage);
    }

    public function test_noPricesInAnyOutput(): void
    {
        $this->pageFacts->method('breadcrumb')->willReturn([]);
        $this->requestStack->push(Request::create('/de/php-training/workshop'));

        $this->provider->registerCourse(
            ['title' => 'Workshop', 'trainerItems' => [['id' => 7, 'fullName' => 'Roland Golla']]],
            ['excerpt' => ['description' => 'Tagessatz 1.200 Euro']],
        );

        $json = $this->provider->renderGraph(['title' => 'Workshop'], [], 'uuid');
        self::assertIsString($json);

        self::assertStringNotContainsString('"offers"', $json);
        self::assertStringNotContainsString('"price"', $json);
        self::assertStringNotContainsString('"priceSpecification"', $json);
    }
}
