<?php

namespace Bangpound\Bloomerang\Api\Tests;

use Bangpound\Bloomerang\Api\Client;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ClientTest extends TestCase
{
    public function testGetCustomFieldsByTypeRequestsTheTypedPathAndReturnsDecodedJson(): void
    {
        $requestedUrl = '';
        $mock = new MockHttpClient(function (string $method, string $url) use (&$requestedUrl) {
            $requestedUrl = $url;

            return new MockResponse(json_encode(['Results' => [['Id' => 20481, 'PickType' => 'Freeform']]], JSON_THROW_ON_ERROR));
        }, 'https://example.com/v2/');

        $client = new Client($mock);
        $result = $client->getCustomFieldsByType('Transaction');

        $this->assertSame(20481, $result['Results'][0]['Id']);
        $this->assertSame('Freeform', $result['Results'][0]['PickType']);
        $this->assertStringContainsString('customFields/{type}/{?isActive}', $requestedUrl);
    }
}
