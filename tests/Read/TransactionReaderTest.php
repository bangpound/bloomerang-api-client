<?php

namespace Bangpound\Bloomerang\Api\Tests\Read;

use Bangpound\Bloomerang\Api\Read\TransactionReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class TransactionReaderTest extends TestCase
{
    public function testItPagesUntilTheResultsRunOut(): void
    {
        $mock = new MockHttpClient([
            new MockResponse(json_encode(['ResultCount' => 2, 'Results' => [['Id' => 1], ['Id' => 2]]], JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['ResultCount' => 1, 'Results' => [['Id' => 3]]], JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['ResultCount' => 0, 'Results' => []], JSON_THROW_ON_ERROR)),
        ], 'https://example.com/v2/');

        $reader = new TransactionReader($mock);
        $found = iterator_to_array($reader->forAccount(27989));

        $this->assertSame([1, 2, 3], array_column($found, 'Id'));
    }

    /**
     * An account with nothing must not page forever. TotalFiltered is 0 while
     * Total reports the whole collection -- reading the wrong one is how a
     * paging loop runs away.
     */
    public function testAnAccountWithNoTransactionsStopsImmediately(): void
    {
        $mock = new MockHttpClient([
            new MockResponse(json_encode(['Total' => 73601, 'TotalFiltered' => 0, 'ResultCount' => 0, 'Results' => []], JSON_THROW_ON_ERROR)),
        ], 'https://example.com/v2/');

        $reader = new TransactionReader($mock);

        $this->assertSame([], iterator_to_array($reader->forAccount(985673728)));
        $this->assertSame(1, $mock->getRequestsCount());
    }

    public function testByIdReturnsTheSingleTransaction(): void
    {
        $mock = new MockHttpClient([
            new MockResponse(json_encode(['Id' => 985610241, 'AccountId' => 27989], JSON_THROW_ON_ERROR)),
        ], 'https://example.com/v2/');

        $reader = new TransactionReader($mock);

        $this->assertSame(985610241, $reader->byId(985610241)['Id']);
    }
}
