<?php

declare(strict_types=1);

namespace App\Twig;

use Throwable;
use App\Service\SchemaGraphBuilder;
use App\Service\WordpressService;
use App\Sulu\Service\LatestArticlesService;
use App\Service\YouTubeService;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Custom Twig Extension for NCA functionality
 */
class NcaTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly YouTubeService $youTubeService,
        private readonly WordpressService $wordpressService,
        private readonly LatestArticlesService $latestArticlesService,
        private readonly RequestStack $requestStack,
        private readonly SchemaGraphBuilder $schemaGraphBuilder,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter(
                'nca_canonical_url',
                $this->canonicalUrl(...)
            ),
            new TwigFilter(
                'nca_slugify',
                $this->slugify(...)
            ),
        ];
    }

    public function getFunctions(): array
    {
        return [
        new TwigFunction(
            'youtube',
            $this->playlistItemsListByPlaylistId(...)
        ),
        new TwigFunction(
            'wordpressPosts',
            $this->getWordpressPosts(...)
        ),
        new TwigFunction(
            'latestArticles',
            $this->getLatestArticles(...)
        ),
        new TwigFunction(
            'nca_schema_graph',
            $this->schemaGraph(...)
        ),
        ];
    }

    /**
     * Force the canonical URL onto the live domain, keeping only the path.
     */
    public function canonicalUrl(string $url): string
    {
        $path = \parse_url($url, \PHP_URL_PATH);

        if (!\is_string($path) || '' === $path) {
            $path = '/';
        } elseif (!\str_starts_with($path, '/')) {
            $path = '/' . $path;
        }

        return 'https://nevercodealone.de' . $path;
    }

    /**
     * Build the JSON-LD @graph for the current page (see config/nca_schema.yaml
     * and App\Service\SchemaGraphBuilder). Rendered by
     * templates/partial/schema-graph.html.twig - one script per page.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     *
     * @return array<string, mixed>|null
     */
    public function schemaGraph(array $content = [], array $extension = [], ?string $uuid = null): ?array
    {
        try {
            $request = $this->requestStack->getCurrentRequest();
            if ($request === null) {
                return null;
            }

            return $this->schemaGraphBuilder->build($request->getPathInfo(), $content, $extension, $uuid);
        } catch (Throwable) {
            // Structured data must never break page rendering.
            return null;
        }
    }

    /**
     * Convert a text into a clean ASCII anchor slug (German transliteration).
     */
    public function slugify(string $text): string
    {
        $slug = mb_strtolower(trim($text));
        $slug = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $slug);
        $slug = (string) preg_replace('/[^a-z0-9 -]/', '', $slug);
        $slug = str_replace(' ', '-', $slug);
        $slug = (string) preg_replace('/-+/', '-', $slug);

        return trim($slug, '-');
    }

  /**
    * @return array<int, mixed>
    */
    public function playlistItemsListByPlaylistId(string $playlistId): array
    {
        return $this->youTubeService->getItemsFromChannel($playlistId);
    }

  /**
   * @return array<int, mixed>
   */
    public function getWordpressPosts(): array
    {
        try {
            return $this->wordpressService->getItemsFromBlog();
        } catch (Throwable) {
            return [];
        }
    }

  /**
   * Return the UUIDs of the $limit most recently created published pages
   * for the current request locale. Resolve each via sulu_content_load() in Twig.
   *
   * @return list<string>
   */
    public function getLatestArticles(int $limit = 6): array
    {
        try {
            $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? 'de';

            return $this->latestArticlesService->findLatestArticleUuids($limit, $locale);
        } catch (Throwable) {
            return [];
        }
    }
}
