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
    private Paginator $pages;

    public function __construct(private HttpClientInterface $client)
    {
        $this->pages = new Paginator($client);
    }

    /** @return iterable<int, array<string, mixed>> */
    public function forAccount(int $accountId): iterable
    {
        return $this->search(accountIds: [$accountId]);
    }

    /**
     * Transactions matching every filter given, paged through to the end by
     * Paginator (empty page, or TotalFiltered read; never Total).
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

        yield from $this->pages->all('transactions', $filters);
    }

    /** @return array<string, mixed> */
    public function byId(int $transactionId): array
    {
        return $this->client->request('GET', 'transaction/{id}', [
            'vars' => ['id' => $transactionId],
        ])->toArray();
    }
}
