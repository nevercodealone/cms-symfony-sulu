<?php

declare(strict_types=1);

namespace App\StructuredData;

use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Registers the JSON-LD nodes of the current page into the request scoped
 * SchemaGraphBuilder and renders the graph.
 *
 * Site wide nodes (Organization, WebSite, Person Roland Golla), the WebPage
 * hub, the BreadcrumbList and the page type entities (profile, glossary,
 * consulting, home) are registered centrally when the base layout prints
 * the graph at the end of <body>. Block templates register while the page
 * renders: the faq block template merges the questions into the WebPage
 * node, the training-detail template registers the Course node.
 *
 * Page type dispatch - the URL says where you are:
 *   /{locale}                                   -> home (about Organization)
 *   /{locale}/ueber-uns/nca-team/{slug}         -> profile (ProfilePage + Person)
 *   /{locale}/glossare                          -> glossary overview (DefinedTermSet)
 *   /{locale}/glossare/{glossary}               -> glossary overview (DefinedTermSet)
 *   /{locale}/glossare/{glossary}/{term}        -> glossary term (Article, DefinedTerm,
 *                                                   DefinedTermSet of the parent)
 *   /{locale}/php-consulting                    -> consulting (Service)
 *   /{locale}/vibe-coding/vibe-coding-consulting-> consulting (Service)
 *   training-detail template                    -> training (Course, registered by the template)
 *   anything else                              -> WebPage only
 *   no uuid (error pages, custom routes)       -> no graph
 *
 * Entity data (address, sameAs, persons, contact and author mappings) comes
 * from config/nca_schema.yaml - the same source as the Impressum, never
 * hardcoded in a template.
 */
final class SchemaGraphPageProvider
{
    private const CANONICAL_BASE = 'https://nevercodealone.de';
    private const DEFAULT_LOCALE = 'de';
    private const DEFAULT_WEBSAPCE = 'example';
    private const HOME_PATH_PATTERN = '#^/(?<locale>[a-z]{2})?$#';
    private const TEAM_PATH_PATTERN = '#^/(?<locale>[a-z]{2})/ueber-uns/nca-team/(?<slug>[a-z0-9-]+)/?$#';
    private const GLOSSARY_OVERVIEW_PATTERN = '#^/(?<locale>[a-z]{2})/glossare(/(?<glossary>[a-z0-9-]+))?$#';
    private const GLOSSARY_TERM_PATTERN = '#^/(?<locale>[a-z]{2})/glossare/(?<glossary>[a-z0-9-]+)/(?<term>[a-z0-9-]+)/?$#';
    private const LOCALE_PREFIX_PATTERN = '#^/([a-z]{2})(?=/|$)#';
    private const BERLIN = 'Europe/Berlin';

    /** Locale-stripped paths of the consulting pages (section 3.8). */
    private const CONSULTING_PATHS = [
        '/php-consulting',
        '/vibe-coding/vibe-coding-consulting',
    ];

    private ?int $requestId = null;

    public function __construct(
        private readonly string $configPath,
        private readonly PageFactsProviderInterface $pageFacts,
        private readonly SchemaGraphBuilder $builder,
        private readonly RequestStack $requestStack,
        private readonly ?RequestAnalyzerInterface $requestAnalyzer = null,
    ) {
    }

    /**
     * Register every node of the page and return the JSON-LD graph, or null
     * when the page gets no structured data (error pages, custom routes).
     *
     * @param array<string, mixed> $content   raw page content array ("content" Twig variable)
     * @param array<string, mixed> $extension page extensions ("extension" Twig variable)
     */
    public function renderGraph(array $content, array $extension, ?string $uuid): ?string
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || $uuid === null || $uuid === '') {
            return null; // error pages and custom routes have no content document
        }

        $this->syncRequest($request);

        try {
            $path = rtrim($request->getPathInfo(), '/');
            $canonical = self::CANONICAL_BASE . $path;
            $locale = $this->extractLocale($path);
            $pageType = $this->resolvePageType($path);
            $config = $this->loadConfig();

            $this->registerSiteWideNodes($config);
            $breadcrumb = $this->registerBreadcrumb($uuid, $locale, $canonical);

            match ($pageType) {
                'home' => $this->registerWebPage($canonical, $content, $extension, $config, $this->builder->ref(self::CANONICAL_BASE . '/#organization')),
                'profile' => $this->registerProfileNodes($canonical, $path, $locale, $content, $extension, $uuid, $config),
                'glossary-term' => $this->registerGlossaryTermNodes($canonical, $uuid, $locale, $content, $extension, $config, $breadcrumb),
                'glossary-overview' => $this->registerGlossaryOverviewNodes($canonical, $uuid, $locale, $content, $extension, $config),
                'consulting' => $this->registerConsultingNodes($canonical, $content, $extension, $config),
                default => $this->registerWebPage($canonical, $content, $extension, $config, null),
            };

            $json = $this->builder->toJson();
            $this->builder->reset();

            return $json;
        } catch (Throwable $e) {
            $this->builder->reset();
            throw $e;
        }
    }

    /**
     * FAQ registration from the faq block template: the questions are merged
     * into the WebPage node. On profile pages the questions go to "hasPart"
     * (mainEntity belongs to the Person there), everywhere else to
     * "mainEntity" and the type becomes ["WebPage", "FAQPage"].
     *
     * @param list<array<string, mixed>> $faqs items of one "faqs" block
     */
    public function registerFaq(array $faqs): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || $faqs === []) {
            return;
        }

        $this->syncRequest($request);

        $questions = [];
        foreach ($faqs as $item) {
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

        if ($questions === []) {
            return;
        }

        $path = rtrim($request->getPathInfo(), '/');
        $canonical = self::CANONICAL_BASE . $path;
        $isProfile = (bool) preg_match(self::TEAM_PATH_PATTERN, $path);
        $property = $isProfile ? 'hasPart' : 'mainEntity';

        $webPage = $this->builder->get($canonical . '#webpage') ?? [];
        $existing = $webPage[$property] ?? [];
        $merged = array_merge(is_array($existing) ? $existing : [], $questions);

        $this->builder->merge($canonical . '#webpage', [
            '@type' => 'FAQPage',
            $property => $merged,
        ]);
    }

    /**
     * Course registration from the training-detail template. The instructor
     * list is built from the page trainers (contact id mapping in
     * config/nca_schema.yaml: c7 -> Roland Golla, c41 -> Benjamin Klein,
     * other contacts get a Person node with their name slug and worksFor).
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     */
    public function registerCourse(array $content, array $extension): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return;
        }

        $this->syncRequest($request);

        $config = $this->loadConfig();
        $path = rtrim($request->getPathInfo(), '/');
        $canonical = self::CANONICAL_BASE . $path;

        $excerpt = self::arrayOrNull($extension['excerpt'] ?? null) ?? [];
        $description = self::stringOrNull($excerpt['description'] ?? null);

        $instructors = $this->registerInstructors($content, $config);

        $course = self::filterEmpty([
            '@type' => 'Course',
            '@id' => $canonical . '#course',
            'name' => self::stringOrNull($content['title'] ?? null),
            'description' => $description,
            'provider' => $this->builder->ref(self::CANONICAL_BASE . '/#organization'),
            'instructor' => $instructors,
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
        ]);

        // No offers, no price: the visible day rate stays on the page only.
        $this->builder->add($course);
        $this->builder->merge($canonical . '#webpage', [
            '@type' => 'WebPage',
            'about' => $this->builder->ref($canonical . '#course'),
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
        ]);
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $config
     *
     * @return list<array{'@id': string}>
     */
    private function registerInstructors(array $content, array $config): array
    {
        $trainers = self::arrayOrNull($content['trainerItems'] ?? null) ?? [];
        $contacts = self::arrayOrNull($config['contacts'] ?? null) ?? [];
        $persons = self::arrayOrNull($config['persons'] ?? null) ?? [];

        $instructors = [];
        $seen = [];
        foreach ($trainers as $trainer) {
            if (!is_array($trainer)) {
                continue;
            }

            $slug = $this->contactSlug($trainer, $contacts, $persons);
            if ($slug === null || isset($seen[$slug])) {
                continue;
            }

            $seen[$slug] = true;
            $this->registerPersonNode($slug, $config, self::stringOrNull($trainer['fullName'] ?? null));
            $instructors[] = $this->builder->ref(self::CANONICAL_BASE . '/#' . $slug);
        }

        return $instructors;
    }

    /**
     * @param array<string, mixed> $trainer
     * @param array<string, mixed> $contacts
     * @param array<string, mixed> $persons
     */
    private function contactSlug(array $trainer, array $contacts, array $persons): ?string
    {
        $id = $trainer['id'] ?? null;
        if (is_int($id) || (is_string($id) && $id !== '')) {
            $slug = self::stringOrNull($contacts[$id] ?? null);
            if ($slug !== null) {
                return $slug;
            }
        }

        // fallback: match the config persons by name, else the name slug
        $fullName = self::stringOrNull($trainer['fullName'] ?? null);
        if ($fullName === null) {
            return null;
        }

        foreach ($persons as $slug => $person) {
            if (is_array($person) && ($person['name'] ?? null) === $fullName) {
                return (string) $slug;
            }
        }

        $slug = $this->slugify($fullName);

        return $slug === '' ? null : $slug;
    }

    /**
     * Site wide entities on every page (section 3.4): Organization with
     * founder, WebSite with publisher, Person Roland Golla with worksFor.
     *
     * @param array<string, mixed> $config
     */
    private function registerSiteWideNodes(array $config): void
    {
        $organization = self::arrayOrNull($config['organization'] ?? null) ?? [];
        $website = self::arrayOrNull($config['website'] ?? null) ?? [];
        $root = self::CANONICAL_BASE . '/';

        $logoUrl = self::stringOrNull($organization['logo'] ?? null);
        $logo = $logoUrl !== null ? self::filterEmpty([
            '@type' => 'ImageObject',
            '@id' => self::CANONICAL_BASE . '/#logo',
            'url' => $logoUrl,
        ]) : null;

        $this->builder->add(self::filterEmpty([
            '@type' => 'Organization',
            '@id' => self::CANONICAL_BASE . '/#organization',
            'name' => self::stringOrNull($organization['name'] ?? null),
            'alternateName' => self::stringOrNull($organization['alternateName'] ?? null),
            'url' => self::stringOrNull($organization['url'] ?? null) ?? $root,
            'logo' => $logo,
            'founder' => $this->builder->ref(self::CANONICAL_BASE . '/#roland-golla'),
            'address' => $this->addressNode($organization),
            'sameAs' => self::stringList($organization['sameAs'] ?? null),
        ]));

        $this->builder->add(self::filterEmpty([
            '@type' => 'WebSite',
            '@id' => self::CANONICAL_BASE . '/#website',
            'url' => $root,
            'name' => self::stringOrNull($website['name'] ?? null) ?? self::stringOrNull($organization['name'] ?? null),
            'alternateName' => self::stringOrNull($website['alternateName'] ?? null) ?? self::stringOrNull($organization['alternateName'] ?? null),
            'publisher' => $this->builder->ref(self::CANONICAL_BASE . '/#organization'),
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
        ]));

        $this->registerPersonNode('roland-golla', $config);
    }

    /**
     * Register a Person node from the config data. Unknown persons (e.g.
     * trainers without a config entry) get a minimal node with their name
     * and worksFor, so references never dangle. Registering twice merges:
     * the site wide registration (Roland, always rendered after the block
     * registrations) fills in the full data.
     *
     * @param array<string, mixed> $config
     */
    private function registerPersonNode(string $slug, array $config, ?string $fallbackName = null): void
    {
        $persons = self::arrayOrNull($config['persons'] ?? null) ?? [];
        $person = self::arrayOrNull($persons[$slug] ?? null) ?? [];

        $name = self::stringOrNull($person['name'] ?? null) ?? $fallbackName;
        if ($name === null) {
            return; // Person.name is the only required property - without it there is no node
        }

        // url only for team members with a profile page (config persons)
        $url = null;
        if ($person !== []) {
            $url = self::stringOrNull($person['url'] ?? null)
                ?? self::CANONICAL_BASE . '/' . self::DEFAULT_LOCALE . '/ueber-uns/nca-team/' . $slug;
        }

        $this->builder->add(self::filterEmpty([
            '@type' => 'Person',
            '@id' => self::CANONICAL_BASE . '/#' . $slug,
            'name' => $name,
            'url' => $url,
            'image' => self::stringOrNull($person['image'] ?? null),
            'jobTitle' => self::stringOrNull($person['jobTitle'] ?? null),
            'worksFor' => $this->builder->ref(self::CANONICAL_BASE . '/#organization'),
            'hasOccupation' => $this->occupationNodes($person),
            'memberOf' => $this->programMembershipNode($person),
            'subjectOf' => $this->subjectOfNode($person),
            'knowsAbout' => $this->knowsAboutList($person),
            'sameAs' => self::stringList($person['sameAs'] ?? null),
        ]));
    }

    /**
     * Roles of a person as Occupation nodes, without a seniority level
     * ("Senior" is a level, not an occupation).
     *
     * @param array<int|string, mixed> $person
     *
     * @return list<array<string, mixed>>
     */
    private function occupationNodes(array $person): array
    {
        $nodes = [];
        foreach (self::stringList($person['occupations'] ?? null) as $name) {
            $nodes[] = ['@type' => 'Occupation', 'name' => $name];
        }

        return $nodes;
    }

    /**
     * Membership in a program (Cypress Ambassador Program). It belongs to
     * the Person only and is never registered on the Organization.
     *
     * @param array<int|string, mixed> $person
     *
     * @return array<string, mixed>|null
     */
    private function programMembershipNode(array $person): ?array
    {
        $membership = self::arrayOrNull($person['memberOf'] ?? null);
        $programName = self::stringOrNull($membership['programName'] ?? null);
        if ($membership === null || $programName === null) {
            return null;
        }

        $host = self::arrayOrNull($membership['hostingOrganization'] ?? null) ?? [];
        $hostName = self::stringOrNull($host['name'] ?? null);

        return self::filterEmpty([
            '@type' => 'ProgramMembership',
            'programName' => $programName,
            'url' => self::stringOrNull($membership['url'] ?? null),
            'hostingOrganization' => $hostName !== null ? self::filterEmpty([
                '@type' => 'Organization',
                'name' => $hostName,
                'url' => self::stringOrNull($host['url'] ?? null),
            ]) : null,
        ]);
    }

    /**
     * An article about the person (subjectOf, not sameAs: the article is a
     * source about the person, not a profile of the person).
     *
     * @param array<int|string, mixed> $person
     *
     * @return array<string, mixed>|null
     */
    private function subjectOfNode(array $person): ?array
    {
        $article = self::arrayOrNull($person['subjectOf'] ?? null);
        $url = self::stringOrNull($article['url'] ?? null);
        if ($article === null || $url === null) {
            return null;
        }

        return self::filterEmpty([
            '@type' => 'BlogPosting',
            'headline' => self::stringOrNull($article['headline'] ?? null),
            'url' => $url,
            'datePublished' => self::stringOrNull($article['datePublished'] ?? null),
        ]);
    }

    /**
     * knowsAbout entries: a plain string stays a string, a map with "name"
     * and "sameAs" (Wikidata/Wikipedia URL) becomes a Thing.
     *
     * @param array<int|string, mixed> $person
     *
     * @return list<string|array<string, mixed>>
     */
    private function knowsAboutList(array $person): array
    {
        $topics = [];
        foreach (self::arrayOrNull($person['knowsAbout'] ?? null) ?? [] as $topic) {
            if (is_string($topic) && $topic !== '') {
                $topics[] = $topic;
                continue;
            }

            $name = is_array($topic) ? self::stringOrNull($topic['name'] ?? null) : null;
            if ($name === null) {
                continue;
            }

            $sameAs = self::stringOrNull($topic['sameAs'] ?? null);
            $topics[] = $sameAs !== null ? ['@type' => 'Thing', 'name' => $name, 'sameAs' => $sameAs] : $name;
        }

        return $topics;
    }

    /**
     * WebPage hub node (section 3.5) with about target, primary image and
     * breadcrumb reference. Registered last so FAQ and Course data that was
     * merged during rendering only fills in missing properties.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     * @param array<string, mixed> $config
     * @param array{'@id': string}|null $about
     */
    private function registerWebPage(
        string $canonical,
        array $content,
        array $extension,
        array $config,
        ?array $about,
    ): void {
        $seo = self::arrayOrNull($extension['seo'] ?? null) ?? [];

        $hasImage = $this->registerPrimaryImage($canonical, $extension);

        $this->builder->add(self::filterEmpty([
            '@type' => 'WebPage',
            '@id' => $canonical . '#webpage',
            'url' => $canonical,
            'name' => self::stringOrNull($seo['title'] ?? null) ?? self::stringOrNull($content['title'] ?? null),
            'description' => self::stringOrNull($seo['description'] ?? null),
            'isPartOf' => $this->builder->ref(self::CANONICAL_BASE . '/#website'),
            'about' => $about,
            'breadcrumb' => $this->builder->has($canonical . '#breadcrumb') ? $this->builder->ref($canonical . '#breadcrumb') : null,
            'primaryImageOfPage' => $hasImage ? $this->builder->ref($canonical . '#primaryimage') : null,
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
        ]));
    }

    /**
     * @param array<string, mixed> $extension
     */
    private function registerPrimaryImage(string $canonical, array $extension): bool
    {
        $image = $this->excerptImage($extension);
        if ($image === null) {
            return false; // no placeholder/default image - Google requires images to represent the content
        }

        $this->builder->add(self::filterEmpty([
            '@type' => 'ImageObject',
            '@id' => $canonical . '#primaryimage',
            'url' => $image['url'],
            'caption' => $image['caption'],
        ]));

        return true;
    }

    /**
     * BreadcrumbList (section 3.5): full trail, Startseite first, last item
     * without item URL. The homepage gets a single Startseite item so the
     * WebPage breadcrumb reference never dangles.
     *
     * @return array<string, mixed>|null
     */
    private function registerBreadcrumb(string $uuid, string $locale, string $canonical): ?array
    {
        $webspace = $this->requestAnalyzer?->getWebspace()?->getKey() ?? self::DEFAULT_WEBSAPCE;

        try {
            $items = $this->pageFacts->breadcrumb($uuid, $locale, $webspace);
        } catch (Throwable) {
            $items = null;
        }

        if (!is_array($items) || $items === []) {
            return null;
        }

        $elements = [];
        $total = count($items);
        foreach ($items as $index => $item) {
            $entry = [
                '@type' => 'ListItem',
                'position' => count($elements) + 1,
            ];

            if ($index === 0) {
                $entry['name'] = 'Startseite';
                $entry['item'] = self::CANONICAL_BASE . '/';
            } else {
                $title = $this->breadcrumbProperty($item, 'title');
                if ($title === null) {
                    continue;
                }
                $entry['name'] = $title;
            }

            if ($index < $total - 1 && $index > 0) {
                $url = $this->breadcrumbProperty($item, 'url');
                if ($url !== null) {
                    $entry['item'] = $this->absoluteUrl($url, $locale);
                }
            }

            $elements[] = $entry;
        }

        if ($elements === []) {
            return null;
        }

        $node = [
            '@type' => 'BreadcrumbList',
            '@id' => $canonical . '#breadcrumb',
            'itemListElement' => $elements,
        ];
        $this->builder->add($node);

        return $node;
    }

    /**
     * Profile pages (section 3.10): WebPage typed as ProfilePage with
     * mainEntity and about referencing the Person, minimal Article nodes
     * for the page teasers.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     * @param array<string, mixed> $config
     */
    private function registerProfileNodes(
        string $canonical,
        string $path,
        string $locale,
        array $content,
        array $extension,
        string $uuid,
        array $config,
    ): void {
        $slug = '';
        if ((bool) preg_match(self::TEAM_PATH_PATTERN, $path, $matches)) {
            $slug = (string) $matches['slug'];
        }

        $personId = self::CANONICAL_BASE . '/#' . $slug;

        // fallback name for team members without a config entry: the
        // excerpt/page title, so mainEntity never dangles
        $excerpt = self::arrayOrNull($extension['excerpt'] ?? null) ?? [];
        $fallbackName = self::stringOrNull($excerpt['title'] ?? null) ?? self::stringOrNull($content['title'] ?? null);

        $this->registerPersonNode($slug, $config, $fallbackName);

        $seo = self::arrayOrNull($extension['seo'] ?? null) ?? [];
        $hasImage = $this->registerPrimaryImage($canonical, $extension);

        $this->builder->add(self::filterEmpty([
            '@type' => 'ProfilePage',
            '@id' => $canonical . '#webpage',
            'url' => $canonical,
            'name' => self::stringOrNull($seo['title'] ?? null) ?? self::stringOrNull($content['title'] ?? null),
            'isPartOf' => $this->builder->ref(self::CANONICAL_BASE . '/#website'),
            'mainEntity' => $this->builder->ref($personId),
            'about' => $this->builder->ref($personId),
            'breadcrumb' => $this->builder->has($canonical . '#breadcrumb') ? $this->builder->ref($canonical . '#breadcrumb') : null,
            'primaryImageOfPage' => $hasImage ? $this->builder->ref($canonical . '#primaryimage') : null,
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
            'dateModified' => $this->documentDateFor($uuid, $locale, 'changed'),
        ]));

        $this->registerArticleTeasers($content, $locale, $config);
    }

    /**
     * Article teasers on the profile page (section 3.10): minimal nodes with
     * the @id of their own page, so the full Article lives on its own page.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $config
     */
    private function registerArticleTeasers(array $content, string $locale, array $config): void
    {
        $blocks = self::arrayOrNull($content['blocks'] ?? null) ?? [];

        foreach ($blocks as $block) {
            if (!is_array($block) || ($block['type'] ?? null) !== 'page-teaser') {
                continue;
            }

            // Sulu 3 resolves the selection to the target page ("url"); a plain uuid is still accepted.
            $target = $block['page'] ?? null;
            $pageUuid = self::stringOrNull($target);
            $pageUrl = is_array($target) ? self::stringOrNull($target['url'] ?? null) : null;
            if ($pageUuid === null && $pageUrl === null) {
                continue;
            }

            try {
                $page = $pageUrl !== null
                    ? $this->pageFacts->findByUrl($pageUrl, $locale)
                    : $this->pageFacts->find((string) $pageUuid, $locale);
            } catch (Throwable) {
                continue;
            }

            if ($page === null || $page->url === null) {
                continue;
            }

            $url = $page->url;

            $articleCanonical = $this->absoluteUrl($url, $locale);
            $authorSlug = $this->authorSlug($page->authorId, $config);

            $this->builder->add(self::filterEmpty([
                '@type' => 'Article',
                '@id' => $articleCanonical . '#article',
                'headline' => $page->title,
                'url' => $articleCanonical,
                'author' => $this->builder->ref(self::CANONICAL_BASE . '/#' . $authorSlug),
            ]));
        }
    }

    /**
     * Glossary term pages (section 3.7): Article, DefinedTerm and the
     * DefinedTermSet of the parent glossary (so inDefinedTermSet never
     * dangles).
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     * @param array<string, mixed> $config
     * @param array<string, mixed>|null $breadcrumb
     */
    private function registerGlossaryTermNodes(
        string $canonical,
        string $uuid,
        string $locale,
        array $content,
        array $extension,
        array $config,
        ?array $breadcrumb,
    ): void {
        $seo = self::arrayOrNull($extension['seo'] ?? null) ?? [];
        $excerpt = self::arrayOrNull($extension['excerpt'] ?? null) ?? [];
        $authorSlug = $this->authorSlug($this->documentAuthor($uuid, $locale), $config);
        $hasImage = $this->registerPrimaryImage($canonical, $extension);

        $this->builder->add(self::filterEmpty([
            '@type' => 'Article',
            '@id' => $canonical . '#article',
            'headline' => self::stringOrNull($content['title'] ?? null),
            'description' => self::stringOrNull($seo['description'] ?? null),
            'isPartOf' => $this->builder->ref($canonical . '#webpage'),
            'mainEntityOfPage' => $this->builder->ref($canonical . '#webpage'),
            'author' => $this->builder->ref(self::CANONICAL_BASE . '/#' . $authorSlug),
            'publisher' => $this->builder->ref(self::CANONICAL_BASE . '/#organization'),
            'datePublished' => $this->documentDateFor($uuid, $locale, 'created'),
            'dateModified' => $this->documentDateFor($uuid, $locale, 'changed'),
            'image' => $hasImage ? $this->builder->ref($canonical . '#primaryimage') : null,
            'inLanguage' => self::stringOrNull($config['language'] ?? null),
        ]));

        $termsetCanonical = $this->parentGlossaryCanonical($canonical);
        $this->builder->add(self::filterEmpty([
            '@type' => 'DefinedTermSet',
            '@id' => $termsetCanonical . '#termset',
            'name' => $this->breadcrumbParentName($breadcrumb),
            'url' => $termsetCanonical,
        ]));

        $this->builder->add(self::filterEmpty([
            '@type' => 'DefinedTerm',
            '@id' => $canonical . '#term',
            'name' => self::stringOrNull($excerpt['title'] ?? null) ?? self::stringOrNull($content['title'] ?? null),
            'description' => $this->termDescription($content),
            'inDefinedTermSet' => $this->builder->ref($termsetCanonical . '#termset'),
        ]));

        $this->registerWebPage(
            $canonical,
            $content,
            $extension,
            $config,
            $this->builder->ref($canonical . '#term'),
        );
    }

    /**
     * Glossary overview pages (section 3.7): DefinedTermSet with @id, type,
     * name and url.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     * @param array<string, mixed> $config
     */
    private function registerGlossaryOverviewNodes(
        string $canonical,
        string $uuid,
        string $locale,
        array $content,
        array $extension,
        array $config,
    ): void {
        $this->builder->add(self::filterEmpty([
            '@type' => 'DefinedTermSet',
            '@id' => $canonical . '#termset',
            'name' => self::stringOrNull($content['title'] ?? null),
            'url' => $canonical,
        ]));

        $this->registerWebPage(
            $canonical,
            $content,
            $extension,
            $config,
            $this->builder->ref($canonical . '#termset'),
        );
    }

    /**
     * Consulting pages (section 3.8): Service with provider, no offers.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $extension
     * @param array<string, mixed> $config
     */
    private function registerConsultingNodes(string $canonical, array $content, array $extension, array $config): void
    {
        $seo = self::arrayOrNull($extension['seo'] ?? null) ?? [];

        $this->builder->add(self::filterEmpty([
            '@type' => 'Service',
            '@id' => $canonical . '#service',
            'name' => self::stringOrNull($content['title'] ?? null),
            'serviceType' => self::stringOrNull($content['title'] ?? null),
            'description' => self::stringOrNull($seo['description'] ?? null),
            'provider' => $this->builder->ref(self::CANONICAL_BASE . '/#organization'),
            'areaServed' => 'DE',
            'url' => $canonical,
        ]));

        $this->registerWebPage(
            $canonical,
            $content,
            $extension,
            $config,
            $this->builder->ref($canonical . '#service'),
        );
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
     * First two sentences of the definition block (first headline-paragraphs
     * block with text), reduced to plain text.
     *
     * @param array<string, mixed> $content
     */
    private function termDescription(array $content): ?string
    {
        $blocks = self::arrayOrNull($content['blocks'] ?? null) ?? [];

        foreach ($blocks as $block) {
            if (!is_array($block) || ($block['type'] ?? null) !== 'headline-paragraphs') {
                continue;
            }

            $text = '';
            foreach (self::arrayOrNull($block['items'] ?? null) ?? [] as $item) {
                if (is_array($item) && self::stringOrNull($item['description'] ?? null) !== null) {
                    $text = (string) $item['description'];
                    break;
                }
            }

            if ($text === '') {
                continue;
            }

            $plain = trim((string) strip_tags($text));
            if ($plain === '') {
                return null;
            }

            $sentences = preg_split('/(?<=[.!?])\s+/u', $plain, 3, PREG_SPLIT_NO_EMPTY) ?: [];

            return implode(' ', array_slice($sentences, 0, 2));
        }

        return null;
    }

    /**
     * Canonical URL of the parent glossary (term pages live one level below
     * their glossary overview page).
     */
    private function parentGlossaryCanonical(string $canonical): string
    {
        return preg_replace('#/[^/]+$#', '', $canonical) ?? $canonical;
    }

    /**
     * Title of the parent page (the second to last breadcrumb item), used
     * as the DefinedTermSet name on term pages.
     *
     * @param array<string, mixed>|null $breadcrumb
     */
    private function breadcrumbParentName(?array $breadcrumb): ?string
    {
        $items = $breadcrumb === null ? [] : self::arrayOrNull($breadcrumb['itemListElement'] ?? null) ?? [];
        $count = count($items);
        if ($count < 2) {
            return null;
        }

        $parent = $items[$count - 2];

        return is_array($parent) ? self::stringOrNull($parent['name'] ?? null) : null;
    }

    /**
     * Sulu CMS user id -> person slug (task 1.5: every page stores an
     * author; unmapped users fall back to the default author).
     *
     * @param array<string, mixed> $config
     */
    private function authorSlug(int|string|null $author, array $config): string
    {
        if ($author !== null) {
            $authors = self::arrayOrNull($config['authors'] ?? null) ?? [];
            $slug = self::stringOrNull($authors[$author] ?? null);
            if ($slug !== null) {
                return $slug;
            }
        }

        $defaults = self::arrayOrNull($config['defaults'] ?? null) ?? [];

        return self::stringOrNull($defaults['author'] ?? null) ?? 'roland-golla';
    }

    /**
     * @param array<string, mixed> $extension
     *
     * @return array{url: string, caption: string|null}|null
     */
    private function excerptImage(array $extension): ?array
    {
        $excerpt = self::arrayOrNull($extension['excerpt'] ?? null);
        if ($excerpt === null) {
            return null;
        }

        // Sulu 3 has one excerpt image ("image"); a list ("images") is still read for array fixtures.
        $image = $excerpt['image'] ?? null;
        if ($image === null || $image === []) {
            $image = (self::arrayOrNull($excerpt['images'] ?? null) ?? [])[0] ?? null;
        }
        if ($image === null) {
            return null; // no placeholder/default image
        }

        // Sulu resolves excerpt images to Api\Media objects in the website
        // context, arrays in tests - support both.
        if ($image instanceof \Sulu\Bundle\MediaBundle\Api\Media) {
            $formats = $image->getFormats() ?? [];
            $url = $formats['1920x1080'] ?? $image->getUrl();
            $caption = $image->getTitle();
        } elseif (is_array($image)) {
            $formats = self::arrayOrNull($image['formats'] ?? null) ?? [];
            $url = self::stringOrNull($formats['1920x1080'] ?? null) ?? self::stringOrNull($image['url'] ?? null);
            $caption = self::stringOrNull($image['alt'] ?? null) ?? self::stringOrNull($image['title'] ?? null);
        } else {
            return null;
        }

        if (!is_string($url) || $url === '') {
            return null;
        }

        return [
            'url' => str_starts_with($url, '/') ? self::CANONICAL_BASE . $url : $url,
            'caption' => is_string($caption) && $caption !== '' ? $caption : null,
        ];
    }

    private function documentAuthor(string $uuid, string $locale): ?int
    {
        try {
            return $this->pageFacts->find($uuid, $locale)?->authorId;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param 'created'|'changed' $field
     */
    private function documentDateFor(string $uuid, string $locale, string $field): ?string
    {
        try {
            $page = $this->pageFacts->find($uuid, $locale);
        } catch (Throwable) {
            return null;
        }

        $date = 'created' === $field ? $page?->created : $page?->changed;

        return $date instanceof \DateTimeInterface ? self::formatDate($date) : null;
    }

    private function resolvePageType(string $path): string
    {
        if ((bool) preg_match(self::HOME_PATH_PATTERN, $path)) {
            return 'home';
        }

        if ((bool) preg_match(self::GLOSSARY_TERM_PATTERN, $path)) {
            return 'glossary-term';
        }

        if ((bool) preg_match(self::GLOSSARY_OVERVIEW_PATTERN, $path)) {
            return 'glossary-overview';
        }

        if ((bool) preg_match(self::TEAM_PATH_PATTERN, $path)) {
            return 'profile';
        }

        $localeStripped = (string) preg_replace(self::LOCALE_PREFIX_PATTERN, '', $path);
        if (\in_array($localeStripped, self::CONSULTING_PATHS, true)) {
            return 'consulting';
        }

        return 'page';
    }

    private function extractLocale(string $path): string
    {
        $matches = [];
        if ((bool) preg_match(self::LOCALE_PREFIX_PATTERN, $path, $matches)) {
            return $matches[1];
        }

        return self::DEFAULT_LOCALE;
    }

    /**
     * Reset the builder when a new request renders (the functional tests
     * handle several requests with one kernel).
     */
    private function syncRequest(Request $request): void
    {
        $id = spl_object_id($request);
        if ($this->requestId !== $id) {
            $this->builder->reset();
            $this->requestId = $id;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        $config = Yaml::parseFile($this->configPath);

        return is_array($config) ? $config : [];
    }

    private static function formatDate(\DateTimeInterface $date): string
    {
        return \DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new \DateTimeZone(self::BERLIN))
            ->format('Y-m-d\TH:i:sP');
    }

    /**
     * Breadcrumb items are arrays with "title" and "url".
     */
    private static function breadcrumbProperty(mixed $item, string $property): ?string
    {
        if (is_array($item)) {
            return self::stringOrNull($item[$property] ?? null);
        }

        return null;
    }

    private function absoluteUrl(string $url, string $locale): string
    {
        if (str_starts_with($url, 'http')) {
            return $url;
        }

        // Resource locators do not carry the localization prefix - the Twig
        // templates add it with sulu_content_path(), the provider does it here.
        return self::CANONICAL_BASE . '/' . $locale . '/' . ltrim($url, '/');
    }

    private function slugify(string $text): string
    {
        $slug = mb_strtolower(trim($text));
        $slug = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $slug);
        $slug = (string) preg_replace('/[^a-z0-9 -]/', '', $slug);
        $slug = str_replace(' ', '-', $slug);

        return trim((string) preg_replace('/-+/', '-', $slug), '-');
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
