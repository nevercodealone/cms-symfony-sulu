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
 * SchemaMarkupValidator - the command's own structure checks run for real.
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
        $this->assertStringContainsString('3 page(s) passed schema validation.', $tester->getDisplay());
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

    public function testFailsOnMissingExpectedGraphTypes(): void
    {
        $html = self::pageHtml([
            [
                '@type' => 'WebSite',
                '@id' => 'https://nevercodealone.de/de#website',
                'name' => 'Never Code Alone',
            ],
        ]);
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse($html),
        );
        $command = new ValidateSchemaCommand($client, $this->validatorMock());
        $tester = new CommandTester($command);

        $exit = $tester->execute(['--base-url' => self::BASE, '--page' => ['/de']]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('missing expected @graph node types: Organization.', $tester->getDisplay());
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

                return new MockResponse(self::pageHtml(self::homeGraph()));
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
                self::BASE . '/de/glossare/php-glossar/phpstan' => new MockResponse(self::pageHtml(self::articleGraph())),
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
     * @return array<int, array<string, mixed>>
     */
    private static function homeGraph(): array
    {
        return [
            [
                '@type' => 'Organization',
                '@id' => 'https://nevercodealone.de/de#organization',
                'name' => 'Never Code Alone',
            ],
            [
                '@type' => 'WebSite',
                '@id' => 'https://nevercodealone.de/de#website',
                'name' => 'Never Code Alone',
                'publisher' => ['@id' => 'https://nevercodealone.de/de#organization'],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function profileGraph(): array
    {
        return [
            [
                '@type' => 'ProfilePage',
                '@id' => 'https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#profile',
                'mainEntity' => ['@id' => 'https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person'],
            ],
            [
                '@type' => 'Person',
                '@id' => 'https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person',
                'name' => 'Roland Golla',
                'worksFor' => [
                    '@type' => 'Organization',
                    '@id' => 'https://nevercodealone.de/de#organization',
                    'name' => 'Never Code Alone',
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function articleGraph(): array
    {
        return [
            [
                '@type' => 'Article',
                '@id' => 'https://nevercodealone.de/de/glossare/php-glossar/phpstan#article',
                'author' => [
                    '@type' => 'Person',
                    '@id' => 'https://nevercodealone.de/de/ueber-uns/nca-team/roland-golla#person',
                    'name' => 'Roland Golla',
                ],
            ],
            [
                '@type' => 'BreadcrumbList',
                '@id' => 'https://nevercodealone.de/de/glossare/php-glossar/phpstan#breadcrumb',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Glossare'],
                ],
            ],
            [
                '@type' => 'FAQPage',
                '@id' => 'https://nevercodealone.de/de/glossare/php-glossar/phpstan#faq',
                'mainEntity' => [
                    ['@type' => 'Question', 'name' => 'Q?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'A.']],
                ],
            ],
        ];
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
