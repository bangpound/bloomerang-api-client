<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\TransactionWriter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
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

        return new TransactionWriter($mock);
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
