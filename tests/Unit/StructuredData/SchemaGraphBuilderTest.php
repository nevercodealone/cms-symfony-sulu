<?php

declare(strict_types=1);

namespace App\Tests\Unit\StructuredData;

use App\StructuredData\SchemaGraphBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the request scoped JSON-LD collector (OpenSpec change
 * add-connected-schema-graph, task 2.3): dedup by @id, property merge,
 * @type merge to array, exception without @id or @type, real umlauts in
 * output, unescaped slashes, "</" escaping.
 */
class SchemaGraphBuilderTest extends TestCase
{
    private SchemaGraphBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new SchemaGraphBuilder();
    }

    public function test_addDeduplicatesByAtId(): void
    {
        $this->builder->add(['@type' => 'Organization', '@id' => 'https://x/#organization', 'name' => 'A']);
        $this->builder->add(['@type' => 'Organization', '@id' => 'https://x/#organization', 'url' => 'https://x/']);

        $graph = $this->builder->toArray();

        self::assertCount(1, $graph['@graph']);
        self::assertSame('A', $graph['@graph'][0]['name']);
        self::assertSame('https://x/', $graph['@graph'][0]['url']);
    }

    public function test_mergeReplacesPropertiesButMergesTypes(): void
    {
        $this->builder->merge('https://x/#webpage', ['@type' => 'WebPage', 'name' => 'old']);
        $this->builder->merge('https://x/#webpage', ['@type' => 'FAQPage', 'name' => 'new']);

        $graph = $this->builder->toArray()['@graph'][0];

        self::assertSame('new', $graph['name'], 'non-@type properties are replaced');
        self::assertSame(['WebPage', 'FAQPage'], $graph['@type'], '@type values are merged into an array');
    }

    public function test_mergeTypesDeduplicatesAndCollapsesToSingleString(): void
    {
        $this->builder->merge('https://x/#webpage', ['@type' => 'WebPage']);
        $this->builder->merge('https://x/#webpage', ['@type' => 'WebPage']);

        self::assertSame('WebPage', $this->builder->toArray()['@graph'][0]['@type']);

        $this->builder->merge('https://x/#webpage', ['@type' => 'FAQPage']);
        $this->builder->merge('https://x/#webpage', ['@type' => ['FAQPage', 'ProfilePage']]);

        self::assertSame(['WebPage', 'FAQPage', 'ProfilePage'], $this->builder->toArray()['@graph'][0]['@type']);
    }

    public function test_mergeCreatesTheNodeWhenMissing(): void
    {
        $this->builder->merge('https://x/#webpage', ['@type' => 'FAQPage', 'mainEntity' => []]);

        $node = $this->builder->toArray()['@graph'][0];

        self::assertSame('https://x/#webpage', $node['@id']);
        self::assertSame('FAQPage', $node['@type']);
    }

    public function test_addThrowsWithoutAtId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('@id');

        $this->builder->add(['@type' => 'Organization']);
    }

    public function test_addThrowsWithoutAtType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('@type');

        $this->builder->add(['@id' => 'https://x/#organization']);
    }

    public function test_refReturnsAtIdOnlyNode(): void
    {
        self::assertSame(['@id' => 'https://x/#organization'], $this->builder->ref('https://x/#organization'));
    }

    public function test_hasAndReset(): void
    {
        $this->builder->add(['@type' => 'WebSite', '@id' => 'https://x/#website']);

        self::assertTrue($this->builder->has('https://x/#website'));
        self::assertSame(['@id' => 'https://x/#website', '@type' => 'WebSite'], $this->builder->get('https://x/#website'));

        $this->builder->reset();

        self::assertFalse($this->builder->has('https://x/#website'));
        self::assertNull($this->builder->get('https://x/#website'));
        self::assertSame([], $this->builder->toArray()['@graph']);
    }

    public function test_getReturnsNullForUnknownId(): void
    {
        self::assertNull($this->builder->get('https://x/#unknown'));
    }

    public function test_toArrayKeepsRegistrationOrderAndContext(): void
    {
        $this->builder->add(['@type' => 'WebSite', '@id' => 'https://x/#website']);
        $this->builder->add(['@type' => 'WebPage', '@id' => 'https://x/y#webpage']);

        self::assertSame('https://schema.org', $this->builder->toArray()['@context']);
        self::assertSame('https://x/#website', $this->builder->toArray()['@graph'][0]['@id']);
        self::assertSame('https://x/y#webpage', $this->builder->toArray()['@graph'][1]['@id']);
    }

    public function test_toJsonKeepsUmlautsAsRealUtf8AndUnescapesSlashes(): void
    {
        $this->builder->add([
            '@type' => 'Person',
            '@id' => 'https://x/#roland-golla',
            'name' => 'Roland Golla, Gründer für Duisburg',
            'url' => 'https://x/de/ueber-uns/nca-team/roland-golla',
        ]);

        $json = $this->builder->toJson();

        self::assertStringContainsString('Roland Golla, Gründer für Duisburg', $json);
        self::assertStringContainsString('https://x/de/ueber-uns/nca-team/roland-golla', $json);
        self::assertStringNotContainsString('\u00fc', $json);
        self::assertStringNotContainsString('\/', $json, 'slashes must not be escaped');
    }

    public function test_toJsonEscapesClosingTagSequences(): void
    {
        $this->builder->add([
            '@type' => 'Answer',
            '@id' => 'https://x/#answer',
            'text' => 'HTML like </script> and </p> inside a value',
        ]);

        $json = $this->builder->toJson();

        self::assertStringNotContainsString('</script>', $json);
        self::assertStringNotContainsString('</p>', $json);
        self::assertStringContainsString('<\/script>', $json);
        self::assertStringContainsString('<\/p>', $json);

        // still valid JSON with the original value
        $decoded = json_decode($json, true);
        self::assertSame('HTML like </script> and </p> inside a value', $decoded['@graph'][0]['text']);
    }

    public function test_collectDanglingIds(): void
    {
        $graph = [
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'WebPage', '@id' => 'https://x/y#webpage', 'isPartOf' => ['@id' => 'https://x/#website']],
                ['@id' => 'https://x/#website', '@type' => 'WebSite'],
            ],
        ];

        self::assertSame([], SchemaGraphBuilder::collectDanglingIds($graph));

        $dangling = [
            '@graph' => [
                ['@type' => 'WebPage', '@id' => 'https://x/y#webpage', 'isPartOf' => ['@id' => 'https://x/#missing']],
            ],
        ];

        self::assertSame(['https://x/#missing'], SchemaGraphBuilder::collectDanglingIds($dangling));
    }
}
