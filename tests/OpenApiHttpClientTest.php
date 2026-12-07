<?php

namespace Bangpound\Bloomerang\Api\Tests;

use Bangpound\Bloomerang\Api\OpenApiHttpClient;
use League\OpenAPIValidation\PSR7\Exception\Validation\InvalidBody;
use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use League\OpenAPIValidation\Schema\Exception\TypeMismatch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Request validation, end to end through a real league/openapi-psr7-validator.
 *
 * The spec is a tiny invented one, not Bloomerang's: these tests pin what the
 * decorator hands the validator (method, absolute URL, headers, json body), so
 * that a validator upgrade or a change here that stops validating anything
 * real fails CI instead of passing silently.
 */
class OpenApiHttpClientTest extends TestCase
{
    private const SPEC = <<<'YAML'
openapi: 3.0.3
info: { title: test, version: '1' }
servers:
  - url: https://api.example.com/v2
paths:
  /transaction/{id}:
    put:
      parameters:
        - { name: id, in: path, required: true, schema: { type: integer } }
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [AccountId]
              properties:
                AccountId: { type: integer }
      responses:
        '200': { description: ok }
  /phones:
    get:
      parameters:
        - { name: X-Trace, in: header, required: true, schema: { type: string } }
      responses:
        '200': { description: ok }
YAML;

    /** @var list<array{method: string, url: string}> */
    private array $sent = [];

    private function client(): OpenApiHttpClient
    {
        $this->sent = [];
        $inner = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->sent[] = ['method' => $method, 'url' => $url];

            return new MockResponse('{}');
        });

        return new OpenApiHttpClient(
            $inner,
            (new ValidatorBuilder())->fromYaml(self::SPEC)->getRequestValidator(),
            'https://api.example.com/v2/',
            'test-key',
        );
    }

    public function testAValidJsonWriteIsValidatedAndSent(): void
    {
        $this->client()->request('PUT', 'transaction/123', ['json' => ['AccountId' => 27989]]);

        $this->assertSame([['method' => 'PUT', 'url' => 'https://api.example.com/v2/transaction/123']], $this->sent);
    }

    /**
     * Refused for the body's CONTENT, not merely for being malformed: InvalidBody
     * caused by the type mismatch. A weaker "some ValidationFailed" assertion
     * still passes when the decorator stops serialising the json option,
     * because the empty request then fails on its missing Content-Type instead.
     */
    public function testAJsonBodyThatViolatesTheSchemaIsRefusedBeforeSending(): void
    {
        $client = $this->client();

        try {
            $client->request('PUT', 'transaction/123', ['json' => ['AccountId' => 'not-an-int']]);
            $this->fail('Expected the request to be refused');
        } catch (InvalidBody $e) {
            $this->assertInstanceOf(TypeMismatch::class, $e->getPrevious());
        }

        $this->assertSame([], $this->sent);
    }

    public function testAHeaderGivenAsANameValueStringIsSeenByTheValidator(): void
    {
        $this->client()->request('GET', 'phones', ['headers' => ['X-Trace: abc']]);

        $this->assertCount(1, $this->sent);
    }

    public function testAMissingRequiredHeaderIsRefused(): void
    {
        $this->expectException(ValidationFailed::class);

        $this->client()->request('GET', 'phones');
    }

    /** @var list<array{method: string, url: string, headers: list<string>}> */
    private array $log = [];

    private function capturing(bool $validate, ?string $baseUri = 'https://api.example.com/v2/', ?string $token = 'test-key'): OpenApiHttpClient
    {
        $this->log = [];
        $inner = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->log[] = ['method' => $method, 'url' => $url, 'headers' => $options['headers']];

            return new MockResponse('{}');
        });
        $validator = $validate ? (new ValidatorBuilder())->fromYaml(self::SPEC)->getRequestValidator() : null;

        return new OpenApiHttpClient($inner, $validator, $baseUri, $token);
    }

    /** @return list<string> */
    private function apiKeyHeaders(): array
    {
        return array_values(array_filter($this->log[0]['headers'], static fn (string $h) => 0 === stripos($h, 'x-api-key')));
    }

    /** @return array<string, array{bool}> */
    public static function validationModes(): array
    {
        return ['with validator' => [true], 'without validator' => [false]];
    }

    #[DataProvider('validationModes')]
    public function testARelativeUrlGetsTheBaseUriAcceptAndApiKey(bool $validate): void
    {
        $client = $this->capturing($validate);

        $client->request('PUT', 'transaction/123', ['json' => ['AccountId' => 1]]);

        $this->assertCount(1, $this->log);
        $this->assertSame('https://api.example.com/v2/transaction/123', $this->log[0]['url']);
        $this->assertContains('X-API-KEY: test-key', $this->log[0]['headers']);
        $this->assertContains('Accept: application/json', $this->log[0]['headers']);
    }

    #[DataProvider('validationModes')]
    public function testAnAbsoluteUrlDoesNotReceiveTheApiKey(bool $validate): void
    {
        $client = $this->capturing($validate);

        $client->request('PUT', 'https://api.example.com/v2/transaction/123', ['json' => ['AccountId' => 1]]);

        $this->assertCount(1, $this->log);
        $this->assertSame([], $this->apiKeyHeaders());
    }

    /**
     * "//host/path" has no scheme, so it looks relative, but it names its own
     * host: resolved against the base URI it keeps that host (RFC 3986 5.2.2).
     * The key must never go with it.
     */
    #[DataProvider('validationModes')]
    public function testASchemeRelativeUrlIsRefusedRatherThanSentTheApiKey(bool $validate): void
    {
        $client = $this->capturing($validate);

        try {
            $client->request('GET', '//attacker.example/v2/constituents');
            $this->fail('A scheme-relative URL was sent.');
        } catch (\Symfony\Component\HttpClient\Exception\InvalidArgumentException) {
        }

        $this->assertSame([], $this->log);
    }

    #[DataProvider('validationModes')]
    public function testACallerSuppliedBaseUriDoesNotReceiveTheApiKey(bool $validate): void
    {
        $client = $this->capturing($validate);

        $client->request('PUT', 'transaction/123', [
            'base_uri' => 'https://api.example.com/v2/',
            'json' => ['AccountId' => 1],
        ]);

        $this->assertCount(1, $this->log);
        $this->assertSame([], $this->apiKeyHeaders());
    }

    #[DataProvider('validationModes')]
    public function testANullApiTokenInjectsNoHeader(bool $validate): void
    {
        $client = $this->capturing($validate, 'https://api.example.com/v2/', null);

        $client->request('PUT', 'transaction/123', ['json' => ['AccountId' => 1]]);

        $this->assertCount(1, $this->log);
        $this->assertSame([], $this->apiKeyHeaders());
        $this->assertContains('Accept: application/json', $this->log[0]['headers']);
    }

    public function testAQueryOptionIsSentOnce(): void
    {
        $client = $this->capturing(false);

        $client->request('GET', 'phones', ['query' => ['skip' => 0, 'take' => 50]]);

        $this->assertSame('https://api.example.com/v2/phones?skip=0&take=50', $this->log[0]['url']);
    }

    /**
     * With zend.exception_ignore_args=0 an exception's trace keeps every
     * frame's arguments. request() must not hold the key in its own $options
     * parameter, or a validation failure leaks the key into logs.
     */
    public function testAValidationFailureDoesNotCarryTheApiKeyInItsTrace(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            $client = $this->client();
            try {
                $client->request('PUT', 'transaction/123', ['json' => ['AccountId' => 'not-an-int']]);
                $this->fail('Expected the request to be refused');
            } catch (ValidationFailed $e) {
                $this->assertFalse($this->traceHoldsString($e, 'test-key'), 'The API key is in the exception trace args');
            }
        } finally {
            ini_set('zend.exception_ignore_args', false === $previous ? '1' : $previous);
        }
    }

    /**
     * Walks trace args (arrays, and the traces of any exception passed as an
     * argument or chained as previous). Other objects are not descended into:
     * they would drag in the PHPUnit runner and this test object.
     */
    private function traceHoldsString(\Throwable $e, string $needle): bool
    {
        for ($t = $e; null !== $t; $t = $t->getPrevious()) {
            foreach ($t->getTrace() as $frame) {
                if ($this->valueHoldsString($frame['args'] ?? [], $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function valueHoldsString(mixed $value, string $needle): bool
    {
        if (\is_string($value)) {
            return str_contains($value, $needle);
        }
        if (\is_array($value)) {
            foreach ($value as $item) {
                if ($this->valueHoldsString($item, $needle)) {
                    return true;
                }
            }
        }
        if ($value instanceof \Throwable) {
            return $this->traceHoldsString($value, $needle);
        }

        return false;
    }
}
