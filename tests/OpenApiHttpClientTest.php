<?php

namespace Bangpound\Bloomerang\Api\Tests;

use Bangpound\Bloomerang\Api\OpenApiHttpClient;
use League\OpenAPIValidation\PSR7\Exception\Validation\InvalidBody;
use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use League\OpenAPIValidation\Schema\Exception\TypeMismatch;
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
}
