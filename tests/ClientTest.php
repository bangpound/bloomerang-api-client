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

    /**
     * The URI template always listed accountId, minAmount, maxAmount and
     * lastModified, but the method never passed them, so a caller could not
     * narrow the result at all.
     */
    public function testGetTransactionsPassesTheFiltersItsTemplateDeclares(): void
    {
        $vars = null;
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use (&$vars) {
            $vars = $options['vars'] ?? null;

            return new MockResponse('{"Results": []}');
        }, 'https://example.com/v2/');

        (new Client($mock))->getTransactions(
            type: 'Donation',
            take: 50,
            accountIds: [27989, 6491],
            minAmount: 10.0,
            maxAmount: 25.5,
            lastModified: new \DateTimeImmutable('2026-12-01T00:00:00-06:00'),
        );

        $this->assertSame([
            'take' => 50,
            'type' => 'Donation',
            'accountId' => '27989|6491',
            'minAmount' => 10.0,
            'maxAmount' => 25.5,
            'lastModified' => '2026-12-01T00:00:00-06:00',
        ], $vars);
    }

    public function testGetTransactionsWithoutFiltersSendsOnlyWhatItWasGiven(): void
    {
        $vars = null;
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use (&$vars) {
            $vars = $options['vars'] ?? null;

            return new MockResponse('{"Results": []}');
        }, 'https://example.com/v2/');

        (new Client($mock))->getTransactions('Donation', 0, 50, 'Date', 'Desc');

        $this->assertSame(['skip' => 0, 'take' => 50, 'orderBy' => 'Date', 'orderDirection' => 'Desc', 'type' => 'Donation'], $vars);
    }
}
