<?php

namespace Bangpound\Bloomerang\Api\Tests\Read;

use Bangpound\Bloomerang\Api\Read\AddressReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class AddressReaderTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    /** @param list<MockResponse> $responses */
    private function reader(array $responses): AddressReader
    {
        $this->urls = [];
        $mock = new MockHttpClient(function (string $method, string $url) use (&$responses): MockResponse {
            $this->urls[] = $url;

            return array_shift($responses) ?? new MockResponse('{"Results": []}');
        }, 'https://example.com/v2/');

        return new AddressReader($mock);
    }

    /** @return array<string, string> */
    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        /** @var array<string, string> $query */
        return $query;
    }

    /**
     * One request covers every constituent: the constituent filter is
     * pipeDelimited in the spec.
     */
    public function testAddressesForSeveralConstituentsComeFromOneFilteredRequest(): void
    {
        $reader = $this->reader([
            new MockResponse('{"Total": 90210, "TotalFiltered": 2, "Start": 0, "ResultCount": 2, "Results": ['
                . '{"Id": 7001, "AccountId": 27989, "Type": "Home", "Street": "12 Sample Row", "IsPrimary": true},'
                . '{"Id": 7002, "AccountId": 6491, "Type": "Work", "Street": "1 Example Plaza", "IsPrimary": true}]}'),
        ]);

        $addresses = iterator_to_array($reader->forConstituents([27989, 6491]));

        $this->assertSame([7001, 7002], array_column($addresses, 'Id'));
        $this->assertCount(1, $this->urls);
        $this->assertStringContainsString('https://example.com/v2/addresses?', $this->urls[0]);
        $this->assertSame(['skip' => '0', 'take' => '50', 'constituent' => '27989|6491'], $this->query($this->urls[0]));
    }

    public function testItPagesUntilTheResultsRunOut(): void
    {
        $page = json_encode(['Results' => array_map(fn (int $i) => ['Id' => $i], range(1, 50))], JSON_THROW_ON_ERROR);
        $reader = $this->reader([
            new MockResponse($page),
            new MockResponse('{"Results": [{"Id": 51}]}'),
            new MockResponse('{"Results": []}'),
        ]);

        $addresses = iterator_to_array($reader->forConstituents([27989]));

        $this->assertCount(51, $addresses);
        $this->assertSame(['0', '50', '100'], array_map(fn (string $u) => $this->query($u)['skip'], $this->urls));
    }

    /**
     * No ids must mean no addresses -- not an unfiltered request, which would
     * page through every address in the database.
     */
    public function testNoConstituentsMeansNoRequest(): void
    {
        $reader = $this->reader([]);

        $this->assertSame([], iterator_to_array($reader->forConstituents([])));
        $this->assertSame([], $this->urls);
    }
}
