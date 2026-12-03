<?php

declare(strict_types=1);

namespace App\Twig;

use App\StructuredData\SchemaGraphPageProvider;
use Throwable;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions for the JSON-LD @graph (see App\StructuredData\*).
 *
 * - schema_graph(): printed once at the end of <body> in the base layouts
 *   via templates/partial/schema-graph.html.twig.
 * - schema_register_faq(): called by the faq block template, merges the
 *   questions into the WebPage node.
 * - schema_register_course(): called by the training-detail template,
 *   registers the Course node and its instructors.
 *
 * Structured data must never break page rendering - every call is guarded.
 */
class SchemaGraphTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly SchemaGraphPageProvider $provider,
    ) {
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'schema_graph',
                $this->schemaGraph(...),
            ),
            new TwigFunction(
                'schema_register_faq',
                $this->registerFaq(...),
            ),
            new TwigFunction(
                'schema_register_course',
                $this->registerCourse(...),
            ),
        ];
    }

    /**
     * Register every node of the current page and return the JSON-LD graph
     * (or null when the page gets no structured data).
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     */
    public function schemaGraph(array $content = [], array $extension = [], ?string $uuid = null): ?string
    {
        try {
            return $this->provider->renderGraph($content, $extension, $uuid);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param list<array<string, mixed>> $faqs
     */
    public function registerFaq(array $faqs = []): void
    {
        try {
            $this->provider->registerFaq($faqs);
        } catch (Throwable) {
            // Structured data must never break page rendering.
        }
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     */
    public function registerCourse(array $content = [], array $extension = []): void
    {
        try {
            $this->provider->registerCourse($content, $extension);
        } catch (Throwable) {
            // Structured data must never break page rendering.
        }
    }
}
