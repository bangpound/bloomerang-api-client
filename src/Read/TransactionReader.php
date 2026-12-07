<?php

namespace Bangpound\Bloomerang\Api\Read;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Transactions: one by id, every one for a constituent, or every one matching
 * the filters GET /transactions takes.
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
     * Measured against production (2026-12-06, read-only, a designation-level
     * text field holding 10-digit ids, 3 samples):
     *  - the whole value must match: a prefix, suffix or middle substring
     *    finds nothing, so this is a safe exact lookup;
     *  - the comparison is looser than string equality: a leading zero, a
     *    trailing ".0" and surrounding spaces all still match, so values that
     *    differ only in that way are not told apart;
     *  - customFieldValue without customFieldId is HTTP 400, so it is refused
     *    here before sending. customFieldId alone is accepted (what it filters
     *    on was not measured).
     *
     * accountIds, ids and transactionNumbers: null means not filtering on
     * that field; an empty list means "none of these", so it makes no request
     * and yields nothing. An empty filter would be sent as no filter and page
     * the whole collection, so a computed list that came out empty must never
     * reach the API.
     *
     * @param list<int>|null    $accountIds  constituent Ids, not AccountNumbers
     * @param list<string>      $types       Donation, Pledge, PledgePayment, RecurringDonation, RecurringDonationPayment
     * @param list<int>|null    $ids
     * @param list<int>|null    $transactionNumbers
     * @param 'Amount'|'CreatedDate'|'Date'|'LastModifiedDate'|null $orderBy
     * @param 'Asc'|'Desc'|null $orderDirection
     *
     * @return iterable<int, array<string, mixed>>
     *
     * @throws \InvalidArgumentException when iterated with customFieldValue
     *                                   but no customFieldId; nothing is sent
     */
    public function search(
        ?array $accountIds = null,
        array $types = [],
        ?array $ids = null,
        ?array $transactionNumbers = null,
        ?float $minAmount = null,
        ?float $maxAmount = null,
        ?\DateTimeInterface $lastModified = null,
        ?int $customFieldId = null,
        ?string $customFieldValue = null,
        ?string $orderBy = null,
        ?string $orderDirection = null,
    ): iterable {
        if ($customFieldValue !== null && $customFieldId === null) {
            throw new \InvalidArgumentException('customFieldValue needs customFieldId; Bloomerang answers HTTP 400 without it');
        }

        if ($accountIds === [] || $ids === [] || $transactionNumbers === []) {
            return;
        }

        $filters = array_filter([
            'accountId' => $accountIds === null ? null : implode('|', $accountIds),
            'type' => $types === [] ? null : implode('|', $types),
            'id' => $ids === null ? null : implode('|', $ids),
            'transactionNumber' => $transactionNumbers === null ? null : implode('|', $transactionNumbers),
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

    /**
     * @return array<string, mixed>
     *
     * @throws \Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface when no transaction has that Id (404)
     */
    public function byId(int $transactionId): array
    {
        return $this->client->request('GET', 'transaction/{id}', [
            'vars' => ['id' => $transactionId],
        ])->toArray();
    }
}
