<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\SchemaMarkupValidator;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Response;

class SchemaMarkupValidatorTest extends TestCase
{
    public function testValidatesMarkupAndStripsTheXssiPrefix(): void
    {
        $body = ")]}'\n" . (string) json_encode([
            'numObjects' => 3,
            'totalNumErrors' => 0,
            'totalNumWarnings' => 1,
        ]);
        $client = new MockHttpClient(new MockResponse($body, [
            'http_code' => Response::HTTP_OK,
            'response_headers' => ['Content-Type' => 'application/json'],
        ]));
        $validator = new SchemaMarkupValidator($client);

        $result = $validator->validateMarkup('<script type="application/ld+json">{"@context":"https://schema.org"}</script>');

        $this->assertSame(['numObjects' => 3, 'totalNumErrors' => 0, 'totalNumWarnings' => 1], $result);
    }

    public function testThrowsWhenTheValidatorReportsAFetchError(): void
    {
        $body = ")]}'" . (string) json_encode(['fetchError' => 'NOT_FOUND', 'numObjects' => 0]);
        $client = new MockHttpClient(new MockResponse($body));
        $validator = new SchemaMarkupValidator($client);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('could not process the markup');

        $validator->validateMarkup('not-a-url');
    }

    public function testThrowsOnNonJsonResponse(): void
    {
        $client = new MockHttpClient(new MockResponse('<html>blocked</html>'));
        $validator = new SchemaMarkupValidator($client);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('returned no JSON');

        $validator->validateMarkup('whatever');
    }

    public function testPostsTheMarkupAsHtmlFormParameter(): void
    {
        $callback = static function (string $method, string $url, array $options): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame('https://validator.schema.org/validate', $url);
            self::assertSame('html=' . rawurlencode('<p>markup</p>'), $options['body']);

            return new MockResponse(
                ")]}'" . (string) json_encode(['numObjects' => 0, 'totalNumErrors' => 0, 'totalNumWarnings' => 0]),
            );
        };

        $validator = new SchemaMarkupValidator(new MockHttpClient($callback));
        $result = $validator->validateMarkup('<p>markup</p>');

        $this->assertSame(0, $result['totalNumErrors']);
    }
}
