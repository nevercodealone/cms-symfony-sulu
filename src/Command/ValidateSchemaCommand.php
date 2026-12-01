<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\SchemaGraphBuilder;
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
 * Used in the CI pipeline (trigger_test stage) before the Cypress jobs run,
 * through the kernel-free bin/validate-schema.php (bin/console boots the Sulu
 * kernel, which needs a database connection):
 *   php bin/validate-schema.php --base-url=https://user:pass@stage.example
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
    ];
    private const TEAM_PATH_PATTERN = '#^/[a-z]{2}/ueber-uns/nca-team/[a-z0-9-]+/?$#';
    private const HOME_PATH_PATTERN = '#^/?[a-z]{2}/?$#';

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
                'Page path to validate (repeatable, defaults to the three page types)',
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
     * @graph node types, no dangling @id references.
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

        $types = [];
        foreach ($graph['@graph'] as $node) {
            if (is_array($node) && isset($node['@type']) && is_string($node['@type'])) {
                $types[] = $node['@type'];
            }
        }

        $missing = array_diff($this->expectedTypes($page), $types);
        if ($missing !== []) {
            return [sprintf('missing expected @graph node types: %s.', implode(', ', $missing))];
        }

        $dangling = SchemaGraphBuilder::collectDanglingIds($graph);
        if ($dangling !== []) {
            return [sprintf(
                'dangling @id references (not defined in the same graph): %s.',
                implode(', ', $dangling),
            )];
        }

        return [];
    }

    /**
     * The same page-type dispatch as SchemaGraphBuilder, expressed as the
     * node types each page type must emit. Only the always-present types are
     * required (BreadcrumbList and FAQPage are page-content dependent).
     *
     * @return list<string>
     */
    private function expectedTypes(string $page): array
    {
        if (preg_match(self::HOME_PATH_PATTERN, $page) === 1) {
            return ['Organization', 'WebSite'];
        }

        if (preg_match(self::TEAM_PATH_PATTERN, $page) === 1) {
            return ['ProfilePage', 'Person'];
        }

        return ['Article'];
    }
}
