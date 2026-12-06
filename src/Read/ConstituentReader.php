<?php

namespace Bangpound\Bloomerang\Api\Read;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Constituents.
 */
final readonly class ConstituentReader
{
    private Paginator $pages;

    public function __construct(HttpClientInterface $client)
    {
        $this->pages = new Paginator($client);
    }

    /**
     * Every constituent the search matches, across all pages.
     * Client::searchConstituents() returns one page only.
     *
     * Bloomerang's search is general (names, emails, addresses), so the
     * results are candidates to check, not matches. Quote an email address to
     * search for it as one term.
     *
     * @param 'Individual'|'Organization'|'Household'|null $type
     *
     * @return iterable<int, array<string, mixed>>
     */
    public function search(string $term, ?string $type = null): iterable
    {
        // A blank term is no filter: the request would page through every
        // constituent in the database.
        if (trim($term) === '') {
            return;
        }

        yield from $this->pages->all('constituents/search', array_filter(
            ['search' => $term, 'type' => $type],
            fn ($value) => $value !== null,
        ));
    }
}
