<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\TransactionWriter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\UriTemplateHttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

class TransactionWriterTest extends TestCase
{
    /** @var array{method: string, url: string, body: mixed} */
    private array $sent = ['method' => '', 'url' => '', 'body' => null];

    private function writer(MockResponse $response): TransactionWriter
    {
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use ($response) {
            $this->sent = ['method' => $method, 'url' => $url, 'body' => $options['body'] ?? null];

            return $response;
        }, 'https://example.com/v2/');

        // Consumers' scoped clients expand URI templates; so must this one,
        // or the test would see the unexpanded "transaction/{id}".
        return new TransactionWriter(new UriTemplateHttpClient($mock));
    }

    public function testItPostsTheBodyAsJsonToTransaction(): void
    {
        $this->writer(new MockResponse('{"Id": 1}', ['http_code' => 201]))
            ->create(['AccountId' => 27989, 'Amount' => 25.0]);

        $this->assertSame('POST', $this->sent['method']);
        $this->assertSame('https://example.com/v2/transaction', $this->sent['url']);
        $this->assertIsString($this->sent['body']);
        $this->assertSame(['AccountId' => 27989, 'Amount' => 25.0], json_decode($this->sent['body'], true));
    }

    /**
     * create() has no path parameters, so it must not need a client that
     * expands URI templates: Symfony's CurlHttpClient and NativeHttpClient
     * refuse the "vars" option (MockHttpClient tolerates it, so assert on
     * the options instead of on an exception).
     */
    public function testCreateSendsNoUriTemplateVars(): void
    {
        $options = [];
        $writer = new TransactionWriter(new MockHttpClient(function (string $method, string $url, array $sent) use (&$options) {
            $options = $sent;

            return new MockResponse('{"Id": 1}', ['http_code' => 201]);
        }, 'https://example.com/v2/'));

        $writer->create(['AccountId' => 27989]);

        $this->assertArrayNotHasKey('vars', $options);
    }

    public function testUpdatePutsTheBodyAsJsonToThatTransaction(): void
    {
        $body = ['Designations' => [['Id' => 4401, 'AcknowledgementStatus' => 'Yes']]];

        $result = $this->writer(new MockResponse('{"Id": 985610241, "AccountId": 27989}', ['http_code' => 200]))
            ->update(985610241, $body);

        $this->assertSame('PUT', $this->sent['method']);
        $this->assertSame('https://example.com/v2/transaction/985610241', $this->sent['url']);
        $this->assertIsString($this->sent['body']);
        $this->assertSame($body, json_decode($this->sent['body'], true));
        $this->assertSame(200, $result->status);
        $this->assertFalse($result->isRefused());
    }

    public function testARefusedUpdateIsReturnedWithItsBodyRatherThanThrown(): void
    {
        $result = $this->writer(new MockResponse('{"Message": "AuditTrail is read-only"}', ['http_code' => 400]))
            ->update(985610241, ['AuditTrail' => []]);

        $this->assertSame('{"Message": "AuditTrail is read-only"}', $result->body);
        $this->assertTrue($result->isRefused());
    }

    public function testATransportFailureOnUpdatePropagates(): void
    {
        $this->expectException(TransportExceptionInterface::class);

        $this->writer(new MockResponse('', ['error' => 'connection reset']))->update(985610241, []);
    }

    public function testACreatedTransactionReportsItsId(): void
    {
        $result = $this->writer(new MockResponse('{"Id": 985610241, "AccountId": 27989}', ['http_code' => 201]))
            ->create(['AccountId' => 27989]);

        $this->assertSame(201, $result->status);
        $this->assertSame(985610241, $result->createdId());
        $this->assertFalse($result->isRefused());
    }

    /**
     * A refusal is reported, not thrown: the caller decides whether a 4xx is
     * final, and needs the body to say why.
     */
    public function testARefusalIsReturnedWithItsBodyRatherThanThrown(): void
    {
        $result = $this->writer(new MockResponse('{"Message": "Fund is inactive"}', ['http_code' => 400]))
            ->create(['AccountId' => 27989]);

        $this->assertSame(400, $result->status);
        $this->assertSame('{"Message": "Fund is inactive"}', $result->body);
        $this->assertNull($result->createdId());
        $this->assertTrue($result->isRefused());
    }

    /** 429 means "slow down", not "never". */
    public function testTooManyRequestsIsNotARefusal(): void
    {
        $result = $this->writer(new MockResponse('', ['http_code' => 429]))->create([]);

        $this->assertNull($result->createdId());
        $this->assertFalse($result->isRefused());
    }

    public function testAServerErrorWithANonJsonBodyIsReturnedNotThrown(): void
    {
        $result = $this->writer(new MockResponse('<html>Bad Gateway</html>', ['http_code' => 502]))->create([]);

        $this->assertSame(502, $result->status);
        $this->assertSame('<html>Bad Gateway</html>', $result->body);
        $this->assertNull($result->createdId());
        $this->assertFalse($result->isRefused());
    }

    /** Success without an Id has not demonstrably created anything. */
    public function testASuccessStatusWithoutAnIdIsNotACreation(): void
    {
        $result = $this->writer(new MockResponse('{}', ['http_code' => 200]))->create([]);

        $this->assertNull($result->createdId());
        $this->assertFalse($result->isRefused());
    }

    /**
     * A request that never completed may or may not have created the
     * transaction; the writer does not guess and does not retry.
     */
    public function testATransportFailurePropagates(): void
    {
        $this->expectException(TransportExceptionInterface::class);

        $this->writer(new MockResponse('', ['error' => 'connection reset']))->create([]);
    }
}
