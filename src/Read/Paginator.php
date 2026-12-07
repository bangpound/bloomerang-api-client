<?php

namespace Bangpound\Bloomerang\Api\Read;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Pages a Bloomerang list endpoint to the end. Readers build their filter
 * query and hand it here, so every reader stops for the same reasons.
 *
 * Nothing is requested until the caller starts iterating, so an HTTP error
 * (a 4xx or 5xx, via toArray()) or a transport error is thrown from inside the
 * caller's foreach, at the page that failed -- after earlier pages have
 * already been yielded.
 */
final readonly class Paginator
{
    /** The API's maximum take. */
    public const PAGE_SIZE = 50;

    public function __construct(private HttpClientInterface $client)
    {
    }

    /**
     * @param array<string, scalar> $query filters; skip and take are added here
     *
     * @return iterable<int, array<string, mixed>>
     */
    public function all(string $path, array $query = []): iterable
    {
        for ($skip = 0; ; $skip += self::PAGE_SIZE) {
            $page = $this->client->request('GET', $path, [
                'query' => ['skip' => $skip, 'take' => self::PAGE_SIZE] + $query,
            ])->toArray();

            $results = $page['Results'] ?? [];
            // Never stop on Total: it reports the whole collection regardless
            // of the filter (measured on the live API: an account with zero
            // transactions still reports Total=73601), so looping on it walks
            // the entire collection for a filter that matches nothing. A short
            // page is not a stop signal either: nothing in the response shape
            // guarantees a page below take is the last one. So stop on an
            // empty page, or once TotalFiltered -- the size of the filtered
            // set -- has been read.
            if (!\is_array($results) || $results === []) {
                return;
            }

            // Not `yield from $results`: each page's array restarts its keys
            // at 0, and `yield from` reuses them, so a caller consuming this
            // with iterator_to_array() (which preserves keys) would have
            // page 2's key 0 silently overwrite page 1's -- losing records.
            // A bare `yield $result` has no explicit key, so the generator
            // assigns its own auto-incrementing key across the whole
            // sequence instead of restarting per page.
            foreach ($results as $result) {
                yield $result;
            }

            $totalFiltered = $page['TotalFiltered'] ?? null;
            if (\is_int($totalFiltered) && $skip + \count($results) >= $totalFiltered) {
                return;
            }
        }
    }
}
