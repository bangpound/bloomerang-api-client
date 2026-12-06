<?php

namespace Bangpound\Bloomerang\Api\Tests\Read;

use Bangpound\Bloomerang\Api\Read\ConstituentReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ConstituentReaderTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    /** @param list<MockResponse> $responses */
    private function reader(array $responses): ConstituentReader
    {
        $this->urls = [];
        $mock = new MockHttpClient(function (string $method, string $url) use (&$responses): MockResponse {
            $this->urls[] = $url;

            return array_shift($responses) ?? new MockResponse('{"Results": []}');
        }, 'https://example.com/v2/');

        return new ConstituentReader($mock);
    }

    /** @return array<string, string> */
    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        /** @var array<string, string> $query */
        return $query;
    }

    public function testSearchSendsTheTermAndType(): void
    {
        $reader = $this->reader([new MockResponse('{"Results": []}')]);

        iterator_to_array($reader->search('"donor@example.org"', 'Individual'));

        $this->assertStringContainsString('https://example.com/v2/constituents/search?', $this->urls[0]);
        $this->assertSame(
            ['skip' => '0', 'take' => '50', 'search' => '"donor@example.org"', 'type' => 'Individual'],
            $this->query($this->urls[0])
        );
    }

    public function testATypeThatWasNotGivenIsNotSent(): void
    {
        $reader = $this->reader([new MockResponse('{"Results": []}')]);

        iterator_to_array($reader->search('Doherty'));

        $this->assertSame(['skip' => '0', 'take' => '50', 'search' => 'Doherty'], $this->query($this->urls[0]));
    }

    /**
     * Client::searchConstituents() returns only the first page, so a common
     * name's later matches were never seen.
     */
    public function testItReadsEveryPageNotJustTheFirst(): void
    {
        $page = json_encode(['Results' => array_map(fn (int $i) => ['Id' => $i], range(1, 50))], JSON_THROW_ON_ERROR);
        $reader = $this->reader([
            new MockResponse($page),
            new MockResponse('{"Results": [{"Id": 51}]}'),
            new MockResponse('{"Results": []}'),
        ]);

        $this->assertCount(51, iterator_to_array($reader->search('Smith')));
        $this->assertCount(3, $this->urls);
    }

    /**
     * A blank term is not a narrower search; it would page through every
     * constituent in the database.
     */
    public function testABlankTermMakesNoRequest(): void
    {
        $reader = $this->reader([]);

        $this->assertSame([], iterator_to_array($reader->search('   ')));
        $this->assertSame([], $this->urls);
    }
}
