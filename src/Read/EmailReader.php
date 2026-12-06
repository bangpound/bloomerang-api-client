<?php

namespace Bangpound\Bloomerang\Api\Read;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Email address records.
 */
final readonly class EmailReader
{
    private Paginator $pages;

    public function __construct(HttpClientInterface $client)
    {
        $this->pages = new Paginator($client);
    }

    /**
     * Every email record belonging to any of the given constituents, in one
     * filtered request per page (the constituent filter is pipeDelimited).
     *
     * @param list<int> $constituentIds constituent Ids, not AccountNumbers
     *
     * @return iterable<int, array<string, mixed>>
     */
    public function forConstituents(array $constituentIds): iterable
    {
        // An empty filter is no filter: the request would page through every
        // email address in the database.
        if ($constituentIds === []) {
            return;
        }

        yield from $this->pages->all('emails', ['constituent' => implode('|', $constituentIds)]);
    }
}
