<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\ConstituentWriter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

class ConstituentWriterTest extends TestCase
{
    private const BODY = [
        'Type' => 'Individual',
        'FirstName' => 'Rana',
        'LastName' => 'Example',
        'PrimaryEmail' => ['Type' => 'Home', 'Value' => 'rana@example.org'],
        'PrimaryAddress' => [
            'Type' => 'Home',
            'Street' => '12 Sample Row',
            'City' => 'Springfield',
            'State' => 'IL',
            'PostalCode' => '62701',
            'Country' => 'US',
        ],
    ];

    /** @var array{method: string, url: string, body: mixed} */
    private array $sent = ['method' => '', 'url' => '', 'body' => null];

    private function writer(MockResponse $response): ConstituentWriter
    {
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use ($response) {
            $this->sent = ['method' => $method, 'url' => $url, 'body' => $options['body'] ?? null];

            return $response;
        }, 'https://example.com/v2/');

        return new ConstituentWriter($mock);
    }

    public function testItPostsTheBodyAsJsonToConstituent(): void
    {
        $this->writer(new MockResponse('{"Id": 1}', ['http_code' => 200]))->create(self::BODY);

        $this->assertSame('POST', $this->sent['method']);
        $this->assertSame('https://example.com/v2/constituent', $this->sent['url']);
        $this->assertIsString($this->sent['body']);
        $this->assertSame(self::BODY, json_decode($this->sent['body'], true));
    }

    public function testACreatedConstituentReportsItsId(): void
    {
        $result = $this->writer(new MockResponse('{"Id": 31744, "AccountNumber": 5120, "Type": "Individual"}', ['http_code' => 200]))
            ->create(self::BODY);

        $this->assertSame(200, $result->status);
        $this->assertSame(31744, $result->createdId());
        $this->assertFalse($result->isRefused());
    }

    /**
     * A refusal is reported, not thrown: the caller decides whether a 4xx is
     * final, and needs the body to say why.
     */
    public function testARefusalIsReturnedWithItsBodyRatherThanThrown(): void
    {
        $result = $this->writer(new MockResponse('{"Message": "LastName is required"}', ['http_code' => 400]))
            ->create(['Type' => 'Individual', 'FirstName' => 'Rana']);

        $this->assertSame(400, $result->status);
        $this->assertSame('{"Message": "LastName is required"}', $result->body);
        $this->assertNull($result->createdId());
        $this->assertTrue($result->isRefused());
    }

    /** 429 means "slow down", not "never". */
    public function testTooManyRequestsIsNotARefusal(): void
    {
        $result = $this->writer(new MockResponse('', ['http_code' => 429]))->create(self::BODY);

        $this->assertNull($result->createdId());
        $this->assertFalse($result->isRefused());
    }

    public function testAServerErrorIsReturnedNotThrown(): void
    {
        $result = $this->writer(new MockResponse('<html>Bad Gateway</html>', ['http_code' => 502]))->create(self::BODY);

        $this->assertSame(502, $result->status);
        $this->assertNull($result->createdId());
        $this->assertFalse($result->isRefused());
    }

    /**
     * A request that never completed may or may not have created the
     * constituent; the writer does not guess and does not retry, because a
     * second POST could make a duplicate donor.
     */
    public function testATransportFailurePropagates(): void
    {
        $this->expectException(TransportExceptionInterface::class);

        $this->writer(new MockResponse('', ['error' => 'connection reset']))->create(self::BODY);
    }
}
