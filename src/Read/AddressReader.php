<?php

namespace Bangpound\Bloomerang\Api\Read;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Address records.
 */
final readonly class AddressReader
{
    private Paginator $pages;

    public function __construct(HttpClientInterface $client)
    {
        $this->pages = new Paginator($client);
    }

    /**
     * Every address belonging to any of the given constituents, in one
     * filtered request per page (the constituent filter is pipeDelimited).
     * Each record says which constituent it belongs to (AccountId) and
     * whether it is that constituent's primary address (IsPrimary).
     *
     * @param list<int> $constituentIds constituent Ids, not AccountNumbers
     *
     * @return iterable<int, array<string, mixed>>
     */
    public function forConstituents(array $constituentIds): iterable
    {
        // An empty filter is no filter: the request would page through every
        // address in the database.
        if ($constituentIds === []) {
            return;
        }

        yield from $this->pages->all('addresses', ['constituent' => implode('|', $constituentIds)]);
    }
}
