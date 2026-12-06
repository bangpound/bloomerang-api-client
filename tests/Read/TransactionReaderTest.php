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

    /**
     * @param list<MockResponse> $responses
     * @param list<string>       $urls   filled with each requested URL
     */
    private function reader(array $responses, array &$urls): TransactionReader
    {
        $mock = new MockHttpClient(function (string $method, string $url) use (&$responses, &$urls): MockResponse {
            $urls[] = $url;

            return array_shift($responses) ?? new MockResponse('{"Results": []}');
        }, 'https://example.com/v2/');

        return new TransactionReader($mock);
    }

    /** @return array<string, string> */
    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        /** @var array<string, string> $query */
        return $query;
    }

    /**
     * Array filters are pipeDelimited (explode: false) in the spec, so two
     * accounts are accountId=1|2, not accountId[]=1&accountId[]=2.
     */
    public function testSearchSendsEveryFilterInTheSpecsEncoding(): void
    {
        $urls = [];
        $reader = $this->reader([new MockResponse('{"Results": []}')], $urls);

        iterator_to_array($reader->search(
            accountIds: [27989, 6491],
            types: ['Donation', 'RecurringDonationPayment'],
            minAmount: 10.0,
            maxAmount: 25.5,
            lastModified: new \DateTimeImmutable('2026-12-01T00:00:00-06:00'),
            customFieldId: 267264,
            customFieldValue: '48151623',
            orderBy: 'Date',
            orderDirection: 'Desc',
        ));

        $this->assertSame([
            'skip' => '0',
            'take' => '50',
            'accountId' => '27989|6491',
            'type' => 'Donation|RecurringDonationPayment',
            'minAmount' => '10',
            'maxAmount' => '25.5',
            'lastModified' => '2026-12-01T00:00:00-06:00',
            'customFieldId' => '267264',
            'customFieldValue' => '48151623',
            'orderBy' => 'Date',
            'orderDirection' => 'Desc',
        ], $this->query($urls[0]));
    }

    public function testSearchSendsNoFilterThatWasNotAskedFor(): void
    {
        $urls = [];
        $reader = $this->reader([new MockResponse('{"Results": []}')], $urls);

        iterator_to_array($reader->search());

        $this->assertSame(['skip' => '0', 'take' => '50'], $this->query($urls[0]));
    }

    /**
     * TotalFiltered counts the filtered set, so once that many have been read
     * there is nothing left; asking again would cost a request per search.
     */
    public function testSearchStopsOnceTotalFilteredHasBeenRead(): void
    {
        $urls = [];
        $reader = $this->reader([
            new MockResponse('{"Total": 73601, "TotalFiltered": 2, "Results": [{"Id": 1}, {"Id": 2}]}'),
        ], $urls);

        $found = iterator_to_array($reader->search(customFieldId: 267264, customFieldValue: '48151623'));

        $this->assertSame([1, 2], array_column($found, 'Id'));
        $this->assertCount(1, $urls);
    }

    public function testSearchAdvancesSkipByThePageSize(): void
    {
        $urls = [];
        $page = json_encode(['Results' => array_map(fn (int $i) => ['Id' => $i], range(1, 50))], JSON_THROW_ON_ERROR);
        $reader = $this->reader([new MockResponse($page), new MockResponse('{"Results": []}')], $urls);

        iterator_to_array($reader->search(accountIds: [27989]));

        $this->assertSame(['0', '50'], array_map(fn (string $u) => $this->query($u)['skip'], $urls));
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
