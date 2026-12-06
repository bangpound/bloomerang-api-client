<?php

namespace Bangpound\Bloomerang\Api\Write;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Creates transactions.
 *
 * Never retries: a POST that is sent twice can create two transactions, so
 * whether to try again -- after checking for a duplicate -- is the caller's
 * decision. An HTTP error comes back as a WriteResult rather than an
 * exception, with the body, so the caller can tell a refusal from a hiccup.
 */
final readonly class TransactionWriter
{
    public function __construct(private HttpClientInterface $client)
    {
    }

    /**
     * @param array<string, mixed> $body a POST /transaction body; sent with the
     *                                   json option, so OpenApiHttpClient
     *                                   validates it
     *
     * @throws TransportExceptionInterface when the request never completed; it
     *                                     may or may not have created anything
     */
    public function create(array $body): WriteResult
    {
        $response = $this->client->request('POST', 'transaction', ['json' => $body]);

        // getContent(false) neither throws on an error status nor leaves the
        // response unchecked for its destructor to throw.
        return new WriteResult($response->getStatusCode(), $response->getContent(false));
    }
}
