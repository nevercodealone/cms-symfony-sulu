<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Remote semantic validation via the public Schema Markup Validator
 * (validator.schema.org).
 *
 * API contract (verified 2026-12-01):
 *   POST https://validator.schema.org/validate
 *   Content-Type: application/x-www-form-urlencoded
 *   body: html=<markup>  -> content mode (also works for basic-auth
 *                           protected stages, because we fetch the page
 *                           ourselves and post the markup)
 *   body: url=<url>      -> url mode (the validator fetches the page itself)
 *
 * The JSON response is prefixed with the XSSI guard ")]}'" and carries
 * numObjects, totalNumErrors and totalNumWarnings.
 */
class SchemaMarkupValidator
{
    private const ENDPOINT = 'https://validator.schema.org/validate';
    private const XSSI_PREFIX = ")]}'";

    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * Validate markup (a full HTML page or a raw JSON-LD script) against the
     * schema.org vocabulary.
     *
     * @return array{numObjects: int, totalNumErrors: int, totalNumWarnings: int}
     *
     * @throws RuntimeException when the validator is unreachable or answers
     *                           with something unexpected
     */
    public function validateMarkup(string $markup): array
    {
        $response = $this->httpClient->request('POST', self::ENDPOINT, [
            'body' => ['html' => $markup],
            'timeout' => 60,
        ]);

        $payload = $response->getContent();
        if (str_starts_with($payload, self::XSSI_PREFIX)) {
            $payload = substr($payload, strlen(self::XSSI_PREFIX));
        }

        $decoded = json_decode(trim($payload), true);
        if (!is_array($decoded)) {
            throw new RuntimeException('The schema.org validator returned no JSON.');
        }

        if (isset($decoded['fetchError'])) {
            throw new RuntimeException(
                'The schema.org validator could not process the markup: ' . (string) $decoded['fetchError'],
            );
        }

        return [
            'numObjects' => (int) ($decoded['numObjects'] ?? 0),
            'totalNumErrors' => (int) ($decoded['totalNumErrors'] ?? 0),
            'totalNumWarnings' => (int) ($decoded['totalNumWarnings'] ?? 0),
        ];
    }
}
