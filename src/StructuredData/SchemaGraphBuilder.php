<?php

declare(strict_types=1);

namespace App\StructuredData;

/**
 * Request scoped collector for the JSON-LD @graph of the current page.
 *
 * Templates and block renderers register nodes (add/merge) while the page
 * renders; the base layout prints the collected graph once at the end of
 * <body> (see App\StructuredData\SchemaGraphPageProvider and the Twig
 * function schema_graph()).
 *
 * Nodes are deduplicated by @id: registering the same @id twice merges the
 * properties (@type values are merged into an array without duplicates),
 * so the FAQ block template can merge "FAQPage" into the WebPage node
 * before the page hub itself is registered.
 */
class SchemaGraphBuilder
{
    /** @var array<string, array<string, mixed>> */
    private array $nodes = [];

    /** @param array<string, mixed> $node */
    public function add(array $node): void
    {
        if (!isset($node['@id'], $node['@type'])) {
            throw new \InvalidArgumentException('Schema node needs @id and @type.');
        }

        $this->merge((string) $node['@id'], $node);
    }

    /**
     * Merge properties into the node with the given @id (created if missing).
     *
     * @param array<string, mixed> $props
     */
    public function merge(string $id, array $props): void
    {
        $current = $this->nodes[$id] ?? ['@id' => $id];

        foreach ($props as $key => $value) {
            if ($key === '@type' && isset($current['@type'])) {
                $current['@type'] = $this->mergeTypes($current['@type'], $value);
                continue;
            }
            $current[$key] = $value;
        }

        $this->nodes[$id] = $current;
    }

    /** @return array{'@id': string} */
    public function ref(string $id): array
    {
        return ['@id' => $id];
    }

    public function has(string $id): bool
    {
        return isset($this->nodes[$id]);
    }

    /**
     * The node with the given @id as currently collected (without @id/@type
     * merge), or null - used to append to list properties of already
     * registered nodes (e.g. FAQ questions from multiple faq blocks).
     *
     * @return array<string, mixed>|null
     */
    public function get(string $id): ?array
    {
        return $this->nodes[$id] ?? null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph' => array_values($this->nodes),
        ];
    }

    /**
     * Compact JSON with real UTF-8 characters and unescaped slashes. "</"
     * sequences inside values are escaped as "<\/" so the script tag cannot
     * be closed from inside a value.
     */
    public function toJson(): string
    {
        $json = json_encode(
            $this->toArray(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return str_replace('</', '<\/', (string) $json);
    }

    /**
     * Drop every collected node (kernel.reset / new request).
     */
    public function reset(): void
    {
        $this->nodes = [];
    }

    /**
     * Collect every "@id" that is referenced (appears without a "@type") but
     * is not defined (no node with "@type" carries it) inside the given
     * JSON-LD graph. Shared by the unit, functional and console command
     * validations.
     *
     * @param array<string, mixed> $graph
     *
     * @return list<string>
     */
    public static function collectDanglingIds(array $graph): array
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

    /**
     * @param string|list<string> $a
     * @param string|list<string> $b
     *
     * @return string|list<string>
     */
    private function mergeTypes(string|array $a, string|array $b): string|array
    {
        $types = array_values(array_unique(array_merge((array) $a, (array) $b)));

        return count($types) === 1 ? $types[0] : $types;
    }
}
