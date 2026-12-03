<?php

declare(strict_types=1);

namespace App\Command;

use App\StructuredData\SchemaGraphBuilder;
use App\Service\SchemaMarkupValidator;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Validates the rendered JSON-LD schema graph of a deployment.
 *
 * Two layers per page:
 *   1. local structure - exactly one ld+json script, expected @graph node
 *      types per page type, no dangling @id references
 *   2. remote semantics - the markup is posted to validator.schema.org
 *      (content mode via SchemaMarkupValidator, so basic-auth protected
 *      stages work) and must come back with zero errors
 *
 * Used in the CI pipeline (trigger_test stage) before the Cypress jobs run:
 *   php bin/console nca:schema:validate --base-url=https://user:pass@stage.example
 *
 * Userinfo in the base URL is converted to basic auth credentials for the
 * page fetch, the validator itself receives the markup directly. Exits
 * non-zero on any violation.
 */
#[AsCommand(
    name: 'nca:schema:validate',
    description: 'Validate the rendered JSON-LD schema graph of a deployment (structure + schema.org validator)'
)]
class ValidateSchemaCommand extends Command
{
    private const DEFAULT_BASE_URL = 'http://localhost';
    private const DEFAULT_PAGES = [
        '/de',
        '/de/ueber-uns/nca-team/roland-golla',
        '/de/glossare/php-glossar/phpstan',
        '/de/glossare/php-glossar',
        '/de/glossare',
        '/de/php-consulting',
        '/de/php-training/cypress-io-workshop',
        '/de/vibe-coding/vibe-coding-consulting',
    ];
    private const TEAM_PATH_PATTERN = '#^/[a-z]{2}/ueber-uns/nca-team/[a-z0-9-]+/?$#';
    private const HOME_PATH_PATTERN = '#^/?[a-z]{2}/?$#';
    private const GLOSSARY_TERM_PATTERN = '#^/[a-z]{2}/glossare/[a-z0-9-]+/[a-z0-9-]+/?$#';
    private const GLOSSARY_OVERVIEW_PATTERN = '#^/[a-z]{2}/glossare(/[a-z0-9-]+)?/?$#';
    private const CONSULTING_PATHS = [
        '/php-consulting',
        '/vibe-coding/vibe-coding-consulting',
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SchemaMarkupValidator $schemaMarkupValidator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'base-url',
                'b',
                InputOption::VALUE_REQUIRED,
                'Base URL of the deployment (userinfo https://user:pass@host becomes basic auth)',
                self::DEFAULT_BASE_URL,
            )
            ->addOption(
                'page',
                'p',
                InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED,
                'Page path to validate (repeatable, defaults to the page types of the schema graph)',
                [],
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $baseUrl = rtrim((string) $input->getOption('base-url'), '/');
        $pages = (array) $input->getOption('page');
        if ($pages === []) {
            $pages = self::DEFAULT_PAGES;
        }

        [$url, $auth] = self::splitUserInfo($baseUrl);

        $failures = 0;
        foreach ($pages as $page) {
            $page = (string) $page;
            $failures += $this->validatePage($url . $page, $auth, $page, $output);
        }

        if ($failures > 0) {
            $output->writeln(sprintf('<error>FAILED</error> %d page validation(s) failed.', $failures));

            return Command::FAILURE;
        }

        $output->writeln(sprintf('<info>OK</info> %d page(s) passed schema validation.', count($pages)));

        return Command::SUCCESS;
    }

    /**
     * Splits userinfo (https://user:pass@host) into the bare URL and the
     * basic auth string for the HttpClient.
     *
     * @return array{0: string, 1: string|null}
     */
    private static function splitUserInfo(string $baseUrl): array
    {
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException(sprintf('Invalid base URL "%s".', $baseUrl));
        }

        $url = $parts['scheme'] . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $url .= ':' . $parts['port'];
        }

        $auth = null;
        if (isset($parts['user'])) {
            $auth = $parts['user'] . (isset($parts['pass']) ? ':' . $parts['pass'] : '');
        }

        return [$url, $auth];
    }

    private function validatePage(string $pageUrl, ?string $auth, string $page, OutputInterface $output): int
    {
        $output->write(sprintf('Validating <info>%s</info> ... ', $page));

        try {
            $html = $this->fetchPage($pageUrl, $auth);
        } catch (Throwable $e) {
            $output->writeln(sprintf('<error>FAILED</error> could not fetch the page (%s).', $e->getMessage()));

            return 1;
        }

        $errors = $this->localStructureErrors($html, $page);
        if ($errors !== []) {
            $output->writeln('<error>FAILED</error>');
            foreach ($errors as $error) {
                $output->writeln('  - ' . $error);
            }

            return 1;
        }

        try {
            $result = $this->schemaMarkupValidator->validateMarkup($html);
        } catch (Throwable $e) {
            $output->writeln(sprintf(
                '<error>FAILED</error> schema.org validator error (%s).',
                $e->getMessage(),
            ));

            return 1;
        }

        if ($result['totalNumErrors'] > 0) {
            $output->writeln(sprintf(
                '<error>FAILED</error> schema.org validator reports %d error(s) and %d warning(s).',
                $result['totalNumErrors'],
                $result['totalNumWarnings'],
            ));

            return 1;
        }

        $output->writeln(sprintf(
            'OK (objects: %d, errors: 0, warnings: %d).',
            $result['numObjects'],
            $result['totalNumWarnings'],
        ));

        return 0;
    }

    private function fetchPage(string $pageUrl, ?string $auth): string
    {
        $options = ['timeout' => 30];
        if ($auth !== null) {
            $options['auth_basic'] = $auth;
        }

        return $this->httpClient->request('GET', $pageUrl, $options)->getContent();
    }

    /**
     * Structural checks on the rendered page: one JSON-LD script, expected
     * @graph node types, site wide nodes, no dangling @id references and
     * one connected graph (no data islands - same logic as the Cypress
     * structured data spec).
     *
     * @return list<string> error messages (empty = structurally valid)
     */
    private function localStructureErrors(string $html, string $page): array
    {
        $matches = [];
        $matchCount = preg_match_all('#<script type="application/ld\+json">\s*(\{.*?\})\s*</script>#s', $html, $matches);
        $scripts = $matchCount === 0 ? [] : $matches[1];

        if (count($scripts) !== 1) {
            return [sprintf('expected exactly one JSON-LD script, found %d.', count($scripts))];
        }

        $graph = json_decode((string) $scripts[0], true);
        if (!is_array($graph) || !is_array($graph['@graph'] ?? null)) {
            return ['the JSON-LD script does not contain a valid @graph.'];
        }

        $nodes = array_values(array_filter($graph['@graph'], 'is_array'));
        $errors = [];

        // @type may be a string or a merged array (WebPage + FAQPage/ProfilePage)
        $types = [];
        $ids = [];
        foreach ($nodes as $node) {
            $ids[] = $node['@id'] ?? null;
            foreach ((array) ($node['@type'] ?? []) as $type) {
                if (is_string($type)) {
                    $types[] = $type;
                }
            }
        }

        if (count(array_unique($ids)) !== count($ids)) {
            $errors[] = 'duplicate @id values in the @graph.';
        }

        $missing = array_diff($this->expectedTypes($page), $types);
        if ($missing !== []) {
            $errors[] = sprintf('missing expected @graph node types: %s.', implode(', ', $missing));
        }

        $dangling = SchemaGraphBuilder::collectDanglingIds($graph);
        if ($dangling !== []) {
            $errors[] = sprintf(
                'dangling @id references (not defined in the same graph): %s.',
                implode(', ', $dangling),
            );
        }

        $components = $this->componentCount($nodes);
        if ($components !== 1) {
            $errors[] = sprintf('data islands: %d connected components in the @graph.', $components);
        }

        return $errors;
    }

    /**
     * The same page-type dispatch as SchemaGraphPageProvider, expressed as
     * the node types each page type must emit. Only the always-present types
     * are required (BreadcrumbList and FAQPage are page-content dependent,
     * the FAQPage type is merged into the WebPage node).
     *
     * @return list<string>
     */
    private function expectedTypes(string $page): array
    {
        $types = ['Organization', 'WebSite', 'Person', 'WebPage'];

        if (preg_match(self::HOME_PATH_PATTERN, $page) === 1) {
            return $types; // about Organization, no further entity
        }

        if (preg_match(self::TEAM_PATH_PATTERN, $page) === 1) {
            // the page hub is typed ProfilePage (merged with FAQPage when
            // the page has FAQ blocks), not WebPage
            $types[] = 'ProfilePage';
            \array_splice($types, array_search('WebPage', $types, true), 1);

            return $types;
        }

        if (preg_match(self::GLOSSARY_TERM_PATTERN, $page) === 1) {
            $types[] = 'Article';
            $types[] = 'DefinedTerm';
            $types[] = 'DefinedTermSet';

            return $types;
        }

        if (preg_match(self::GLOSSARY_OVERVIEW_PATTERN, $page) === 1) {
            $types[] = 'DefinedTermSet';

            return $types;
        }

        $localeStripped = (string) preg_replace('#^/[a-z]{2}(?=/|$)#', '', $page);
        if (\in_array($localeStripped, self::CONSULTING_PATHS, true)) {
            $types[] = 'Service';

            return $types;
        }

        return $types;
    }

    /**
     * Union find over node ids, references count in both directions - the
     * same logic as the Cypress structured data spec.
     *
     * @param list<array<string, mixed>> $nodes
     */
    private function componentCount(array $nodes): int
    {
        /** @var array<string, string> $parent */
        $parent = [];
        $find = static function (string $x) use (&$parent, &$find): string {
            if (($parent[$x] ?? $x) === $x) {
                return $x;
            }

            return $find($parent[$x]);
        };
        $union = static function (string $a, string $b) use (&$parent, $find): void {
            $parent[$find($a)] = $find($b);
        };

        $collectRefs = static function (mixed $value) use (&$collectRefs): array {
            $refs = [];
            if (is_array($value)) {
                $keys = array_keys($value);
                if ($keys === ['@id']) {
                    $refs[] = $value['@id'];
                } else {
                    foreach ($value as $key => $child) {
                        if ($key === '@id') {
                            continue;
                        }
                        foreach ($collectRefs($child) as $ref) {
                            $refs[] = $ref;
                        }
                    }
                }
            }

            return $refs;
        };

        foreach ($nodes as $node) {
            if (is_string($node['@id'] ?? null)) {
                $parent[$node['@id']] = $node['@id'];
            }
        }
        foreach ($nodes as $node) {
            $id = $node['@id'] ?? null;
            if (!is_string($id)) {
                continue;
            }
            foreach ($collectRefs($node) as $ref) {
                if (isset($parent[$ref])) {
                    $union($id, $ref);
                }
            }
        }

        $roots = [];
        foreach (array_keys($parent) as $id) {
            $roots[$find($id)] = true;
        }

        return count($roots);
    }
}
