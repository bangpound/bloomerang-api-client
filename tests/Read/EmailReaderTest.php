<?php

namespace Bangpound\Bloomerang\Api\Tests\Read;

use Bangpound\Bloomerang\Api\Read\EmailReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class EmailReaderTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    /** @param list<MockResponse> $responses */
    private function reader(array $responses): EmailReader
    {
        $this->urls = [];
        $mock = new MockHttpClient(function (string $method, string $url) use (&$responses): MockResponse {
            $this->urls[] = $url;

            return array_shift($responses) ?? new MockResponse('{"Results": []}');
        }, 'https://example.com/v2/');

        return new EmailReader($mock);
    }

    /** @return array<string, string> */
    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        /** @var array<string, string> $query */
        return $query;
    }

    /**
     * One request covers every candidate: the constituent filter is
     * pipeDelimited in the spec.
     */
    public function testEmailsForSeveralConstituentsComeFromOneFilteredRequest(): void
    {
        $reader = $this->reader([
            new MockResponse('{"TotalFiltered": 2, "Results": [{"AccountId": 27989, "Value": "a@example.org"}, {"AccountId": 6491, "Value": "b@example.org"}]}'),
        ]);

        $emails = iterator_to_array($reader->forConstituents([27989, 6491]));

        $this->assertSame(['a@example.org', 'b@example.org'], array_column($emails, 'Value'));
        $this->assertCount(1, $this->urls);
        $this->assertStringContainsString('https://example.com/v2/emails?', $this->urls[0]);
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

        $emails = iterator_to_array($reader->forConstituents([27989]));

        $this->assertCount(51, $emails);
        $this->assertSame(['0', '50', '100'], array_map(fn (string $u) => $this->query($u)['skip'], $this->urls));
    }

    /**
     * No ids must mean no emails -- not an unfiltered request, which would page
     * through every email address in the database.
     */
    public function testNoConstituentsMeansNoRequest(): void
    {
        $reader = $this->reader([]);

        $this->assertSame([], iterator_to_array($reader->forConstituents([])));
        $this->assertSame([], $this->urls);
    }
}
