<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\AddressWriter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\UriTemplateHttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

class AddressWriterTest extends TestCase
{
    private const BODY = [
        'AccountId' => 27989,
        'Type' => 'Home',
        'Street' => '12 Sample Row',
        'City' => 'Springfield',
        'State' => 'IL',
        'PostalCode' => '62701',
        'Country' => 'US',
        'IsPrimary' => true,
    ];

    /** @var array{method: string, url: string, body: mixed} */
    private array $sent = ['method' => '', 'url' => '', 'body' => null];

    private function writer(MockResponse $response): AddressWriter
    {
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use ($response) {
            $this->sent = ['method' => $method, 'url' => $url, 'body' => $options['body'] ?? null];

            return $response;
        }, 'https://example.com/v2/');

        // Consumers' scoped clients expand URI templates; so must this one,
        // or the test would see the unexpanded "address/{id}".
        return new AddressWriter(new UriTemplateHttpClient($mock));
    }

    public function testCreatePostsTheBodyAsJsonToAddress(): void
    {
        $result = $this->writer(new MockResponse('{"Id": 7003, "AccountId": 27989}', ['http_code' => 200]))
            ->create(self::BODY);

        $this->assertSame('POST', $this->sent['method']);
        $this->assertSame('https://example.com/v2/address', $this->sent['url']);
        $this->assertIsString($this->sent['body']);
        $this->assertSame(self::BODY, json_decode($this->sent['body'], true));
        $this->assertSame(7003, $result->createdId());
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
        $writer = new AddressWriter(new MockHttpClient(function (string $method, string $url, array $sent) use (&$options) {
            $options = $sent;

            return new MockResponse('{"Id": 7003}', ['http_code' => 200]);
        }, 'https://example.com/v2/'));

        $writer->create(self::BODY);

        $this->assertArrayNotHasKey('vars', $options);
    }

    public function testUpdatePutsTheBodyAsJsonToThatAddress(): void
    {
        $result = $this->writer(new MockResponse('{"Id": 7001, "AccountId": 27989}', ['http_code' => 200]))
            ->update(7001, self::BODY);

        $this->assertSame('PUT', $this->sent['method']);
        $this->assertSame('https://example.com/v2/address/7001', $this->sent['url']);
        $this->assertIsString($this->sent['body']);
        $this->assertSame(self::BODY, json_decode($this->sent['body'], true));
        $this->assertSame(200, $result->status);
        $this->assertFalse($result->isRefused());
    }

    /**
     * A refusal is reported, not thrown: the caller decides whether a 4xx is
     * final, and needs the body to say why.
     */
    public function testARefusalIsReturnedWithItsBodyRatherThanThrown(): void
    {
        $result = $this->writer(new MockResponse('{"Message": "Country is required"}', ['http_code' => 400]))
            ->create(['AccountId' => 27989, 'Type' => 'Home']);

        $this->assertSame('{"Message": "Country is required"}', $result->body);
        $this->assertNull($result->createdId());
        $this->assertTrue($result->isRefused());
    }

    public function testAServerErrorOnUpdateIsReturnedNotThrown(): void
    {
        $result = $this->writer(new MockResponse('<html>Bad Gateway</html>', ['http_code' => 502]))
            ->update(7001, self::BODY);

        $this->assertSame(502, $result->status);
        $this->assertFalse($result->isRefused());
    }

    public function testATransportFailurePropagates(): void
    {
        $this->expectException(TransportExceptionInterface::class);

        $this->writer(new MockResponse('', ['error' => 'connection reset']))->create(self::BODY);
    }
}
