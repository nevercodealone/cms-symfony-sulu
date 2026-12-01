<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Sulu\Bundle\PageBundle\Document\BasePageDocument;
use Sulu\Bundle\WebsiteBundle\Navigation\NavigationItem;
use Sulu\Bundle\WebsiteBundle\Navigation\NavigationMapperInterface;
use Sulu\Component\DocumentManager\DocumentManagerInterface;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Builds the JSON-LD @graph for a page from the request path, the page content
 * and the entity data in config/nca_schema.yaml.
 *
 * Dispatch - the URL says where you are:
 *   /{locale}                            -> Organization + WebSite
 *   /{locale}/ueber-uns/nca-team/{slug}  -> ProfilePage -> Person ({slug} = config key)
 *   anything else                        -> Article + FAQPage + BreadcrumbList
 *   no uuid (error pages, custom routes) -> no graph
 *
 * Every @id referenced inside a graph is also defined in that graph (as an
 * inline node), so no page emits dangling references.
 */
class SchemaGraphBuilder
{
    private const CANONICAL_BASE = 'https://nevercodealone.de';
    private const DEFAULT_LOCALE = 'de';
    private const DEFAULT_WEBSAPCE = 'example';
    private const SCHEMA_ORG = 'https://schema.org';
    private const TEAM_PATH_PATTERN = '#^/(?<locale>[a-z]{2})/ueber-uns/nca-team/(?<slug>[a-z0-9-]+)/?$#';
    private const LOCALE_PREFIX_PATTERN = '#^/(?<locale>[a-z]{2})(/|$)#';
    private const BERLIN = 'Europe/Berlin';

    public function __construct(
        private readonly string $configPath,
        private readonly NavigationMapperInterface $navigationMapper,
        private readonly DocumentManagerInterface $documentManager,
        private readonly ?RequestAnalyzerInterface $requestAnalyzer = null,
    ) {
    }

    /**
     * @param array<string, mixed> $content   raw page content array ("content" Twig variable)
     * @param array<string, mixed> $extension page extensions ("extension" Twig variable)
     *
     * @return array<string, mixed>|null the full JSON-LD document (with @context/@graph) or null
     */
    public function build(string $path, array $content, array $extension, ?string $uuid): ?array
    {
        if ($uuid === null || $uuid === '') {
            return null; // error pages and custom routes have no content document
        }

        $path = rtrim($path, '/');
        $locale = $this->extractLocale($path);
        $canonical = self::CANONICAL_BASE . $path;

        if ($path === '' || $path === '/' . $locale) {
            return $this->buildHomeGraph();
        }

        $team = [];
        if ((bool) preg_match(self::TEAM_PATH_PATTERN, $path, $team)) {
            return $this->buildProfileGraph($canonical, (string) $team['slug'], $locale, $uuid, $content);
        }

        return $this->buildArticleGraph($canonical, $locale, $uuid, $content, $extension);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHomeGraph(): array
    {
        $config = $this->loadConfig();

        return $this->wrap([
            $this->organizationNode($config, true),
            $this->websiteNode($config),
        ]);
    }

    /**
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>|null
     */
    private function buildProfileGraph(string $canonical, string $slug, string $locale, string $uuid, array $content): ?array
    {
        $config = $this->loadConfig();
        $persons = self::arrayOrNull($config['persons'] ?? null) ?? [];
        $person = self::arrayOrNull($persons[$slug] ?? null) ?? [];

        $name = self::stringOrNull($person['name'] ?? null) ?? self::stringOrNull($content['title'] ?? null);
        if ($name === null) {
            return null; // Person.name is the only required property - without it there is no graph
        }

        $personNode = self::filterEmpty([
            '@type' => 'Person',
            '@id' => $canonical . '#person',
            'name' => $name,
            'jobTitle' => self::stringOrNull($person['jobTitle'] ?? null),
            'image' => self::stringOrNull($person['image'] ?? null),
            'url' => $canonical,
            'worksFor' => $this->organizationNode($config, false),
            'sameAs' => self::stringList($person['sameAs'] ?? null),
        ]);

        $profilePage = self::filterEmpty([
            '@type' => 'ProfilePage',
            '@id' => $canonical . '#profile',
            'mainEntity' => ['@id' => $canonical . '#person'],
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
            'dateModified' => $this->documentDate($uuid, $locale, 'changed'),
        ]);

        return $this->wrap([$profilePage, $personNode]);
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     *
     * @return array<string, mixed>
     */
    private function buildArticleGraph(string $canonical, string $locale, string $uuid, array $content, array $extension): array
    {
        $config = $this->loadConfig();
        $seo = self::arrayOrNull($extension['seo'] ?? null) ?? [];

        $article = self::filterEmpty([
            '@type' => 'Article',
            '@id' => $canonical . '#article',
            'headline' => self::stringOrNull($seo['title'] ?? null) ?? self::stringOrNull($content['title'] ?? null),
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
            'mainEntityOfPage' => $canonical,
            'datePublished' => $this->documentDate($uuid, $locale, 'published'),
            'dateModified' => $this->documentDate($uuid, $locale, 'changed'),
            'image' => $this->excerptImage($extension),
            'author' => $this->personReference($config),
            'publisher' => $this->organizationNode($config, false),
        ]);

        $nodes = [$article];

        $breadcrumb = $this->breadcrumbNode($uuid, $locale, $canonical);
        if ($breadcrumb !== null) {
            $nodes[] = $breadcrumb;
        }

        $faq = $this->faqNode($content, $canonical);
        if ($faq !== null) {
            $nodes[] = $faq;
        }

        return $this->wrap($nodes);
    }

    /**
     * Full node for the homepage, minimal inline node (name + url + @id) for
     * references from other graphs.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function organizationNode(array $config, bool $full): array
    {
        $organization = self::arrayOrNull($config['organization'] ?? null) ?? [];

        $node = [
            '@type' => 'Organization',
            '@id' => $this->organizationId($config),
            'name' => self::stringOrNull($organization['name'] ?? null),
            'url' => self::stringOrNull($organization['url'] ?? null),
        ];

        if ($full) {
            $node['alternateName'] = self::stringOrNull($organization['alternateName'] ?? null);
            $node['logo'] = self::stringOrNull($organization['logo'] ?? null);
            $node['foundingDate'] = self::stringOrNull($organization['foundingDate'] ?? null);
            $node['telephone'] = self::stringOrNull($organization['telephone'] ?? null);
            $node['address'] = $this->addressNode($organization);
            $node['sameAs'] = self::stringList($organization['sameAs'] ?? null);
            $node['founder'] = $this->personReference($config);
        }

        return self::filterEmpty($node);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function websiteNode(array $config): array
    {
        $website = self::arrayOrNull($config['website'] ?? null) ?? [];
        $url = self::stringOrNull($website['url'] ?? null) ?? self::CANONICAL_BASE . '/' . self::DEFAULT_LOCALE;

        return self::filterEmpty([
            '@type' => 'WebSite',
            '@id' => rtrim($url, '/') . '#website',
            'name' => self::stringOrNull($website['name'] ?? null),
            'alternateName' => self::stringOrNull($website['alternateName'] ?? null),
            'url' => $url,
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
            'publisher' => ['@id' => $this->organizationId($config)],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function organizationId(array $config): string
    {
        $organization = self::arrayOrNull($config['organization'] ?? null) ?? [];
        $url = self::stringOrNull($organization['url'] ?? null) ?? self::CANONICAL_BASE . '/' . self::DEFAULT_LOCALE;

        return rtrim($url, '/') . '#organization';
    }

    /**
     * @param array<string, mixed> $organization
     *
     * @return array<string, mixed>|null
     */
    private function addressNode(array $organization): ?array
    {
        $address = self::arrayOrNull($organization['address'] ?? null);
        if ($address === null) {
            return null;
        }

        $node = self::filterEmpty([
            '@type' => 'PostalAddress',
            'streetAddress' => self::stringOrNull($address['streetAddress'] ?? null),
            'postalCode' => self::stringOrNull($address['postalCode'] ?? null),
            'addressLocality' => self::stringOrNull($address['addressLocality'] ?? null),
            'addressRegion' => self::stringOrNull($address['addressRegion'] ?? null),
            'addressCountry' => self::stringOrNull($address['addressCountry'] ?? null),
        ]);

        return $node === [] ? null : $node;
    }

    /**
     * Inline author node - defined where it is referenced, so article pages
     * (and the homepage founder) never emit a dangling @id.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>|null
     */
    private function personReference(array $config): ?array
    {
        $defaults = self::arrayOrNull($config['defaults'] ?? null) ?? [];
        $slug = self::stringOrNull($defaults['author'] ?? null);
        if ($slug === null) {
            return null;
        }

        $persons = self::arrayOrNull($config['persons'] ?? null) ?? [];
        $person = self::arrayOrNull($persons[$slug] ?? null) ?? [];
        $name = self::stringOrNull($person['name'] ?? null);
        if ($name === null) {
            return null;
        }

        return self::filterEmpty([
            '@type' => 'Person',
            '@id' => $this->personId($slug),
            'name' => $name,
            'url' => $this->personId($slug, false),
        ]);
    }

    private function personId(string $slug, bool $fragment = true): string
    {
        $url = self::CANONICAL_BASE . '/' . self::DEFAULT_LOCALE . '/ueber-uns/nca-team/' . $slug;

        return $fragment ? $url . '#person' : $url;
    }

    /**
     * FAQ extraction mirrors the legacy template exactly: every "faq" content
     * block contributes its "faqs" items, headline => Question.name,
     * subline => Answer.text.
     *
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>|null
     */
    private function faqNode(array $content, string $canonical): ?array
    {
        $blocks = self::arrayOrNull($content['blocks'] ?? null) ?? [];

        $questions = [];
        foreach ($blocks as $block) {
            if (!is_array($block) || ($block['type'] ?? null) !== 'faq') {
                continue;
            }

            foreach (self::arrayOrNull($block['faqs'] ?? null) ?? [] as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $headline = self::stringOrNull($item['headline'] ?? null);
                if ($headline === null) {
                    continue;
                }

                $subline = self::stringOrNull($item['subline'] ?? null);

                $questions[] = self::filterEmpty([
                    '@type' => 'Question',
                    'name' => $headline,
                    'acceptedAnswer' => $subline !== null ? ['@type' => 'Answer', 'text' => $subline] : null,
                ]);
            }
        }

        if ($questions === []) {
            return null;
        }

        return [
            '@type' => 'FAQPage',
            '@id' => $canonical . '#faq',
            'mainEntity' => $questions,
        ];
    }

    /**
     * Same trail as the visible breadcrumb (homepage dropped, last item
     * without item URL) - but only emitted with at least two ListItems, as
     * Google requires.
     *
     * @return array<string, mixed>|null
     */
    private function breadcrumbNode(string $uuid, string $locale, string $canonical): ?array
    {
        $webspace = $this->requestAnalyzer?->getWebspace()?->getKey() ?? self::DEFAULT_WEBSAPCE;

        try {
            $items = $this->navigationMapper->getBreadcrumb($uuid, $webspace, $locale);
        } catch (Throwable) {
            return null;
        }

        if (!is_array($items) || count($items) < 3) {
            return null; // the first item is the homepage - at least two ListItems must remain
        }

        array_shift($items);

        $elements = [];
        $total = count($items);
        foreach ($items as $index => $item) {
            $title = $this->breadcrumbProperty($item, 'title');
            if ($title === null) {
                continue;
            }

            $entry = [
                '@type' => 'ListItem',
                'position' => count($elements) + 1,
                'name' => $title,
            ];

            if ($index < $total - 1) {
                $url = $this->breadcrumbProperty($item, 'url');
                if ($url !== null) {
                    $entry['item'] = $this->absoluteUrl($url, $locale);
                }
            }

            $elements[] = $entry;
        }

        if (count($elements) < 2) {
            return null;
        }

        return [
            '@type' => 'BreadcrumbList',
            '@id' => $canonical . '#breadcrumb',
            'itemListElement' => $elements,
        ];
    }

    /**
     * @param array<string, mixed> $extension
     */
    private function excerptImage(array $extension): ?string
    {
        $excerpt = self::arrayOrNull($extension['excerpt'] ?? null);
        if ($excerpt === null) {
            return null;
        }

        $images = self::arrayOrNull($excerpt['images'] ?? null);
        if ($images === null) {
            return null;
        }

        $image = self::arrayOrNull($images[0] ?? null);
        if ($image === null) {
            return null; // no placeholder/default image - Google requires images to represent the content
        }

        $formats = self::arrayOrNull($image['formats'] ?? null) ?? [];
        $url = self::stringOrNull($formats['1920x1080'] ?? null) ?? self::stringOrNull($image['url'] ?? null);
        if ($url === null) {
            return null;
        }

        return str_starts_with($url, '/') ? self::CANONICAL_BASE . $url : $url;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        $config = Yaml::parseFile($this->configPath);

        return is_array($config) ? $config : [];
    }

    private function documentDate(string $uuid, string $locale, string $field): ?string
    {
        try {
            $document = $this->documentManager->find($uuid, $locale);
        } catch (Throwable) {
            return null;
        }

        if (!$document instanceof BasePageDocument) {
            return null;
        }

        $date = 'published' === $field ? $document->getPublished() : $document->getChanged();

        return $date instanceof DateTimeInterface ? self::formatDate($date) : null;
    }

    private static function formatDate(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone(self::BERLIN))
            ->format('Y-m-d\TH:i:sP');
    }

    private function extractLocale(string $path): string
    {
        $matches = [];
        if ((bool) preg_match(self::LOCALE_PREFIX_PATTERN, $path, $matches)) {
            return (string) $matches['locale'];
        }

        return self::DEFAULT_LOCALE;
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     *
     * @return array<string, mixed>
     */
    private function wrap(array $nodes): array
    {
        $nodes = array_values(array_filter($nodes, static fn (array $node): bool => $node !== []));

        return [
            '@context' => self::SCHEMA_ORG,
            '@graph' => $nodes,
        ];
    }

    /**
     * Breadcrumb items are NavigationItem objects from Sulu (or arrays in tests).
     */
    private static function breadcrumbProperty(mixed $item, string $property): ?string
    {
        if (is_array($item)) {
            return self::stringOrNull($item[$property] ?? null);
        }

        if ($item instanceof NavigationItem) {
            return match ($property) {
                'title' => self::stringOrNull($item->getTitle()),
                'url' => self::stringOrNull($item->getUrl()),
                default => null,
            };
        }

        return null;
    }

    private function absoluteUrl(string $url, string $locale): string
    {
        if (str_starts_with($url, 'http')) {
            return $url;
        }

        // Resource locators do not carry the localization prefix - the Twig
        // templates add it with sulu_content_path(), the builder does it here.
        return self::CANONICAL_BASE . '/' . $locale . '/' . ltrim($url, '/');
    }

    /**
     * Collect every "@id" that is referenced (appears without a "@type") but
     * not defined (no node with "@type" carries it) inside the given JSON-LD
     * graph. Shared by the unit, functional and console command validations.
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
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function filterEmpty(array $node): array
    {
        return array_filter(
            $node,
            static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [] && $value !== false,
        );
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return array<int|string, mixed>|null
     */
    private static function arrayOrNull(mixed $value): ?array
    {
        return is_array($value) && $value !== [] ? $value : null;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $result[] = $item;
            }
        }

        return $result;
    }
}
