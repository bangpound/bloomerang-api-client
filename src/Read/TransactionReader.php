<?php

namespace Bangpound\Bloomerang\Api\Read;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Transactions for one constituent.
 *
 * accountId is the constituent's Id, not its AccountNumber -- verified against
 * production: a transaction reporting AccountId 27989 belongs to the
 * constituent whose Id is 27989 and whose AccountNumber is 6491.
 */
final readonly class TransactionReader
{
    private const PAGE_SIZE = 50;

    public function __construct(private HttpClientInterface $client)
    {
    }

    /** @return iterable<int, array<string, mixed>> */
    public function forAccount(int $accountId): iterable
    {
        for ($skip = 0; ; $skip += self::PAGE_SIZE) {
            $page = $this->client->request('GET', 'transactions', [
                'query' => [
                    'accountId' => $accountId,
                    'skip' => $skip,
                    'take' => self::PAGE_SIZE,
                ],
            ])->toArray();

            $results = $page['Results'] ?? [];
            // Stop only on an empty page, never on Total: Total reports the
            // whole collection regardless of the filter (measured on the live
            // API: an account with zero transactions still reports
            // Total=73601), so looping on it -- or on any comparison against
            // it -- walks all 73,601 transactions for an account that has
            // none. A short-but-nonempty page is not a reliable stop signal
            // either: nothing in the response shape guarantees a page below
            // take is the last one, so this keeps paging until the API says
            // there is nothing left.
            if ($results === []) {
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
        }
    }

    /** @return array<string, mixed> */
    public function byId(int $transactionId): array
    {
        return $this->client->request('GET', 'transaction/{id}', [
            'vars' => ['id' => $transactionId],
        ])->toArray();
    }
}
