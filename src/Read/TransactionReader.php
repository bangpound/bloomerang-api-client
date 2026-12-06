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
        return $this->search(accountIds: [$accountId]);
    }

    /**
     * Transactions matching every filter given, paged through to the end.
     *
     * Each argument maps to the GET /transactions query parameter of the same
     * meaning; an omitted one is not sent. List filters are pipe-delimited, as
     * the spec declares them (style: pipeDelimited, explode: false).
     *
     * customFieldId with customFieldValue finds transactions by a custom value
     * -- for example an external system's id -- without walking the rest.
     *
     * @param list<int>    $accountIds  constituent Ids, not AccountNumbers
     * @param list<string> $types       Donation, Pledge, PledgePayment, RecurringDonation, RecurringDonationPayment
     * @param list<int>    $ids
     * @param list<int>    $transactionNumbers
     * @param 'Amount'|'CreatedDate'|'Date'|'LastModifiedDate'|null $orderBy
     * @param 'Asc'|'Desc'|null $orderDirection
     *
     * @return iterable<int, array<string, mixed>>
     */
    public function search(
        array $accountIds = [],
        array $types = [],
        array $ids = [],
        array $transactionNumbers = [],
        ?float $minAmount = null,
        ?float $maxAmount = null,
        ?\DateTimeInterface $lastModified = null,
        ?int $customFieldId = null,
        ?string $customFieldValue = null,
        ?string $orderBy = null,
        ?string $orderDirection = null,
    ): iterable {
        $filters = array_filter([
            'accountId' => $accountIds === [] ? null : implode('|', $accountIds),
            'type' => $types === [] ? null : implode('|', $types),
            'id' => $ids === [] ? null : implode('|', $ids),
            'transactionNumber' => $transactionNumbers === [] ? null : implode('|', $transactionNumbers),
            'minAmount' => $minAmount,
            'maxAmount' => $maxAmount,
            'lastModified' => $lastModified?->format(\DateTimeInterface::ATOM),
            'customFieldId' => $customFieldId,
            'customFieldValue' => $customFieldValue,
            'orderBy' => $orderBy,
            'orderDirection' => $orderDirection,
        ], fn ($value) => $value !== null);

        for ($skip = 0; ; $skip += self::PAGE_SIZE) {
            $page = $this->client->request('GET', 'transactions', [
                'query' => ['skip' => $skip, 'take' => self::PAGE_SIZE] + $filters,
            ])->toArray();

            $results = $page['Results'] ?? [];
            // Never stop on Total: it reports the whole collection regardless
            // of the filter (measured on the live API: an account with zero
            // transactions still reports Total=73601), so looping on it walks
            // all 73,601 transactions for an account that has none. A short
            // page is not a stop signal either: nothing in the response shape
            // guarantees a page below take is the last one. So stop on an
            // empty page, or once TotalFiltered -- the size of the filtered
            // set -- has been read.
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

            $totalFiltered = $page['TotalFiltered'] ?? null;
            if (\is_int($totalFiltered) && $skip + \count($results) >= $totalFiltered) {
                return;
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
