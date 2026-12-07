<?php

namespace Bangpound\Bloomerang\Api;

use Symfony\Contracts\HttpClient\HttpClientInterface;

readonly class Client
{
    public function __construct(
        private HttpClientInterface $httpClient
    ) {
    }

    /** @return list<array<string, mixed>> A bare list of field definitions (no `Results` envelope), per the spec. */
    public function getCustomFieldsByType(string $type, bool $isActive = true): array
    {
        $response = $this->httpClient->request('GET', 'customFields/{type}/{?isActive}', [
            'vars' => [
                'type' => $type,
                'isActive' => $isActive ? 'true' : 'false',
            ]
        ]);
        return array_values($response->toArray());
    }

    /** @return array<string, mixed> */
    public function searchConstituents(string $search, ?string $type = null, ?int $skip = null, ?int $take = null): array
    {
        $vars = $this->buildSearchParams($search, $type, $skip, $take);
        $response = $this->httpClient->request('GET', 'constituents/search/{?search,type,skip,take}', [
            'vars' => $vars,
        ]);
        return $response->toArray();
    }

    /** @return array<string, string|int> */
    private function buildSearchParams(string $searchTerm, ?string $type, ?int $offset, ?int $limit): array
    {
        $params = ['search' => $searchTerm];

        if ($type !== null) {
            $params['type'] = $type;
        }
        if ($offset !== null) {
            $params['skip'] = $offset;
        }
        if ($limit !== null) {
            $params['take'] = $limit;
        }

        return $params;
    }

    /**
     * @param string|null $type
     * @param int $skip
     * @param int $take
     * @param string $orderBy
     * @param string $orderDirection
     * @param list<int> $accountIds constituent Ids, not AccountNumbers
     * @return array<string, mixed>
     * @throws \Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface
     */
    public function getTransactions(
        ?string $type = null,
        ?int $skip = null,
        ?int $take = null,
        ?string $orderBy = null,
        ?string $orderDirection = null,
        array $accountIds = [],
        ?float $minAmount = null,
        ?float $maxAmount = null,
        ?\DateTimeInterface $lastModified = null,
    ): array {
        $response = $this->httpClient->request('GET', 'transactions/{?skip,take,lastModified,transactionNumber,accountId,id,type,minAmount,maxAmount,orderBy,orderDirection}', [
            'vars' => array_filter([
                'skip' => $skip,
                'take' => $take,
                'orderBy' => $orderBy,
                'orderDirection' => $orderDirection,
                'type' => $type,
                // pipeDelimited in the spec: accountId=1|2
                'accountId' => $accountIds === [] ? null : implode('|', $accountIds),
                'minAmount' => $minAmount,
                'maxAmount' => $maxAmount,
                'lastModified' => $lastModified?->format(\DateTimeInterface::ATOM),
            ], fn ($value) => $value !== null),
        ]);
        return $response->toArray();
    }
}
