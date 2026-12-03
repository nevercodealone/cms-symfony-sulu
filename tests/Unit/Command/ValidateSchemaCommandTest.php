<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\ValidateSchemaCommand;
use App\Service\SchemaMarkupValidator;
use InvalidArgumentException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Unit tests for the nca:schema:validate console command. Page fetching is
 * mocked with MockHttpClient, the remote validation with a mocked
 * SchemaMarkupValidator - the command's own structure checks (expected
 * types, dangling references, data islands) run for real.
 */
class ValidateSchemaCommandTest extends TestCase
{
    private const BASE = 'http://test.example';

    public function testAllDefaultPagesPass(): void
    {
        $command = new ValidateSchemaCommand(new MockHttpClient($this->pageRouter()), $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE]);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('8 page(s) passed schema validation.', $tester->getDisplay());
    }

    public function testFailsWhenTheValidatorReportsErrors(): void
    {
        $command = new ValidateSchemaCommand(new MockHttpClient($this->pageRouter()), $this->validatorMock(2));
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('schema.org validator reports 2 error(s)', $tester->getDisplay());
    }

    public function testFailsWhenNoJsonLdScriptIsRendered(): void
    {
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse('<html><body>no graph here</body></html>'),
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE, '--page' => ['/de']]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('expected exactly one JSON-LD script, found 0.', $tester->getDisplay());
    }

    public function testFailsOnDanglingIdReferences(): void
    {
        $html = self::pageHtml([
            [
                '@type' => 'Article',
                '@id' => 'https://nevercodealone.de/de/x#article',
                'author' => ['@id' => 'https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person'],
            ],
        ]);
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse($html),
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE, '--page' => ['/x']]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('dangling @id references', $tester->getDisplay());
    }

    public function testFailsOnDataIslands(): void
    {
        $html = self::pageHtml([
            [
                '@type' => 'Organization',
                '@id' => 'https://nevercodealone.de/#organization',
                'name' => 'Never Code Alone',
            ],
            [
                '@type' => 'BreadcrumbList',
                '@id' => 'https://nevercodealone.de/de/x#breadcrumb',
                'itemListElement' => [['@type' => 'ListItem', 'position' => 1, 'name' => 'X']],
            ],
        ]);
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse($html),
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE, '--page' => ['/x']]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('data islands: 2 connected components', $tester->getDisplay());
    }    public function testFailsOnDuplicateAtIds(): void
    {
        $node = [
            '@type' => 'Organization',
            '@id' => 'https://nevercodealone.de/#organization',
            'name' => 'Never Code Alone',
        ];
        $html = self::pageHtml([$node, $node]);
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse($html),
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE, '--page' => ['/x']]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('duplicate @id values', $tester->getDisplay());
    }

    public function testFailsOnMissingExpectedGraphTypes(): void
    {
        $html = self::pageHtml([
            [
                '@type' => 'WebSite',
                '@id' => 'https://nevercodealone.de/#website',
                'name' => 'Never Code Alone',
                'publisher' => ['@id' => 'https://nevercodealone.de/#organization'],
            ],
            [
                '@type' => 'Organization',
                '@id' => 'https://nevercodealone.de/#organization',
                'name' => 'Never Code Alone',
                'founder' => ['@id' => 'https://nevercodealone.de/#roland-golla'],
            ],
            [
                '@type' => 'Person',
                '@id' => 'https://nevercodealone.de/#roland-golla',
                'name' => 'Roland Golla',
                'worksFor' => ['@id' => 'https://nevercodealone.de/#organization'],
            ],
            [
                '@type' => 'WebPage',
                '@id' => 'https://nevercodealone.de/de#webpage',
                'isPartOf' => ['@id' => 'https://nevercodealone.de/#website'],
            ],
            // Person type present, but the page type entities of a glossary
            // term page are missing
        ]);
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse($html),
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE, '--page' => ['/de/glossare/php-glossar/phpstan']]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('missing expected @graph node types: Article, DefinedTerm, DefinedTermSet.', $tester->getDisplay());
    }

    public function testProfilePageDoesNotRequireTheWebPageType(): void
    {
        $html = self::pageHtml(self::profileGraph());
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse($html),
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE, '--page' => ['/de/ueber-uns/nca-team/roland-golla']]);

        $this->assertSame(Command::SUCCESS, $exit);
    }

    public function testUserInfoInTheBaseUrlBecomesBasicAuth(): void
    {
        $client = new MockHttpClient(
            static function (string $method, string $url, array $options): MockResponse {
                self::assertSame('GET', $method);
                self::assertSame('https://stage.example/de', $url, 'userinfo must be stripped from the request url');
                self::assertSame(
                    ['Authorization: Basic ' . base64_encode('nca:nca')],
                    $options['normalized_headers']['authorization'] ?? [],
                    'userinfo must become basic auth',
                );

                return new MockResponse(self::pageHtml(self::baseGraph('https://nevercodealone.de/de')));
            },
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => 'https://nca:nca@stage.example', '--page' => ['/de']]);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('1 page(s) passed schema validation.', $tester->getDisplay());
    }

    /**
     * @return callable(string, string, array<string, mixed>): MockResponse
     */
    private function pageRouter(): callable
    {
        return static function (string $method, string $url): MockResponse {
            self::assertSame('GET', $method);

            return match ($url) {
                self::BASE . '/de' => new MockResponse(self::pageHtml(self::homeGraph())),
                self::BASE . '/de/ueber-uns/nca-team/roland-golla' => new MockResponse(self::pageHtml(self::profileGraph())),
                self::BASE . '/de/glossare/php-glossar/phpstan' => new MockResponse(self::pageHtml(self::glossaryTermGraph())),
                self::BASE . '/de/glossare/php-glossar' => new MockResponse(self::pageHtml(self::termSetGraph('/de/glossare/php-glossar'))),
                self::BASE . '/de/glossare' => new MockResponse(self::pageHtml(self::termSetGraph('/de/glossare'))),
                self::BASE . '/de/php-consulting' => new MockResponse(self::pageHtml(self::serviceGraph('/de/php-consulting'))),
                self::BASE . '/de/vibe-coding/vibe-coding-consulting' => new MockResponse(self::pageHtml(self::serviceGraph('/de/vibe-coding/vibe-coding-consulting'))),
                self::BASE . '/de/php-training/cypress-io-workshop' => new MockResponse(self::pageHtml(self::courseGraph())),
                default => throw new InvalidArgumentException('unexpected page url: ' . $url),
            };
        };
    }

    /**
     * @param array<int, array<string, mixed>> $graph
     */
    private static function pageHtml(array $graph): string
    {
        $json = (string) json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return '<html><head><script type="application/ld+json">' . $json . '</script></head></html>';
    }

    /**
     * Site wide nodes + connected WebPage hub of a page, the way the
     * SchemaGraphPageProvider renders it.
     *
     * @param list<string>|null $webPageTypes
     *
     * @return array<int, array<string, mixed>>
     */
    private static function baseGraph(string $canonical, ?array $webPageTypes = null, ?array $about = null): array
    {
        $types = $webPageTypes ?? ['WebPage'];

        return [
            [
                '@type' => 'Organization',
                '@id' => 'https://nevercodealone.de/#organization',
                'name' => 'Never Code Alone',
                'founder' => ['@id' => 'https://nevercodealone.de/#roland-golla'],
            ],
            [
                '@type' => 'WebSite',
                '@id' => 'https://nevercodealone.de/#website',
                'name' => 'Never Code Alone',
                'publisher' => ['@id' => 'https://nevercodealone.de/#organization'],
            ],
            [
                '@type' => 'Person',
                '@id' => 'https://nevercodealone.de/#roland-golla',
                'name' => 'Roland Golla',
                'worksFor' => ['@id' => 'https://nevercodealone.de/#organization'],
            ],
            [
                '@type' => 'BreadcrumbList',
                '@id' => $canonical . '#breadcrumb',
                'itemListElement' => [['@type' => 'ListItem', 'position' => 1, 'name' => 'Startseite']],
            ],
            [
                '@type' => count($types) === 1 ? $types[0] : $types,
                '@id' => $canonical . '#webpage',
                'url' => $canonical,
                'isPartOf' => ['@id' => 'https://nevercodealone.de/#website'],
                'about' => $about,
                'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function homeGraph(): array
    {
        return self::baseGraph('https://nevercodealone.de/de', about: ['@id' => 'https://nevercodealone.de/#organization']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function profileGraph(): array
    {
        $canonical = 'https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla';

        $graph = self::baseGraph($canonical, ['ProfilePage'], ['@id' => 'https://nevercodealone.de/#roland-golla']);
        $graph[4]['mainEntity'] = ['@id' => 'https://nevercodealone.de/#roland-golla'];

        return $graph;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function glossaryTermGraph(): array
    {
        $canonical = 'https://nevercodealone.de/de/glossare/php-glossar/phpstan';

        $graph = self::baseGraph($canonical, about: ['@id' => $canonical . '#term']);
        $graph[] = [
            '@type' => 'Article',
            '@id' => $canonical . '#article',
            'headline' => 'PHPStan',
            'isPartOf' => ['@id' => $canonical . '#webpage'],
            'author' => ['@id' => 'https://nevercodealone.de/#roland-golla'],
            'publisher' => ['@id' => 'https://nevercodealone.de/#organization'],
        ];
        $graph[] = [
            '@type' => 'DefinedTermSet',
            '@id' => 'https://nevercodealone.de/de/glossare/php-glossar#termset',
            'name' => 'PHP Glossar',
            'url' => 'https://nevercodealone.de/de/glossare/php-glossar',
        ];
        $graph[] = [
            '@type' => 'DefinedTerm',
            '@id' => $canonical . '#term',
            'name' => 'PHPStan',
            'inDefinedTermSet' => ['@id' => 'https://nevercodealone.de/de/glossare/php-glossar#termset'],
        ];

        return $graph;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function termSetGraph(string $path): array
    {
        $canonical = 'https://nevercodealone.de' . $path;

        $graph = self::baseGraph($canonical, about: ['@id' => $canonical . '#termset']);
        $graph[] = [
            '@type' => 'DefinedTermSet',
            '@id' => $canonical . '#termset',
            'name' => 'Glossar',
            'url' => $canonical,
        ];

        return $graph;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function serviceGraph(string $path): array
    {
        $canonical = 'https://nevercodealone.de' . $path;

        $graph = self::baseGraph($canonical, about: ['@id' => $canonical . '#service']);
        $graph[] = [
            '@type' => 'Service',
            '@id' => $canonical . '#service',
            'name' => 'PHP Consulting',
            'provider' => ['@id' => 'https://nevercodealone.de/#organization'],
        ];

        return $graph;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function courseGraph(): array
    {
        $canonical = 'https://nevercodealone.de/de/php-training/cypress-io-workshop';

        $graph = self::baseGraph($canonical, about: ['@id' => $canonical . '#course']);
        $graph[] = [
            '@type' => 'Course',
            '@id' => $canonical . '#course',
            'name' => 'Cypress Workshop',
            'provider' => ['@id' => 'https://nevercodealone.de/#organization'],
            'instructor' => [['@id' => 'https://nevercodealone.de/#roland-golla']],
        ];

        return $graph;
    }

    private function validatorMock(
        int $totalNumErrors = 0,
        int $totalNumWarnings = 0,
        int $numObjects = 2,
    ): SchemaMarkupValidator&MockObject {
        $validator = $this->createMock(SchemaMarkupValidator::class);
        $validator->method('validateMarkup')->willReturn([
            'numObjects' => $numObjects,
            'totalNumErrors' => $totalNumErrors,
            'totalNumWarnings' => $totalNumWarnings,
        ]);

        return $validator;
    }
}
