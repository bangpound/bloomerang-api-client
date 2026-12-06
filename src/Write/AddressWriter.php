<?php

namespace Bangpound\Bloomerang\Api\Write;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Creates and updates addresses.
 *
 * Whether a changed address should overwrite an existing one or be added
 * beside it is the caller's rule. Never retries, and an HTTP error comes back
 * as a WriteResult rather than an exception, with the body, so the caller can
 * tell a refusal from a hiccup.
 */
final readonly class AddressWriter
{
    public function __construct(private HttpClientInterface $client)
    {
    }

    /**
     * A POST sent twice can add the same address twice, so whether to try
     * again is the caller's decision.
     *
     * @param array<string, mixed> $body a POST /address body (AccountId, Type
     *                                   and Country at least); sent with the
     *                                   json option, so OpenApiHttpClient
     *                                   validates it
     *
     * @throws TransportExceptionInterface when the request never completed; it
     *                                     may or may not have created anything
     */
    public function create(array $body): WriteResult
    {
        return $this->send('POST', 'address', [], $body);
    }

    /**
     * Not yet measured against production: whether PUT address/{id} changes
     * only the fields sent or blanks the ones left out. Until it is, build
     * $body from the address as read with AddressTranslator and change only
     * what should change, so nothing is lost either way.
     *
     * @param int                  $id   the address Id
     * @param array<string, mixed> $body sent with the json option, so
     *                                   OpenApiHttpClient validates it
     *
     * @throws TransportExceptionInterface when the request never completed; it
     *                                     may or may not have changed anything
     */
    public function update(int $id, array $body): WriteResult
    {
        return $this->send('PUT', 'address/{id}', ['id' => $id], $body);
    }

    /**
     * @param array<string, int>   $vars
     * @param array<string, mixed> $body
     */
    private function send(string $method, string $path, array $vars, array $body): WriteResult
    {
        $response = $this->client->request($method, $path, ['vars' => $vars, 'json' => $body]);

        // getContent(false) neither throws on an error status nor leaves the
        // response unchecked for its destructor to throw.
        return new WriteResult($response->getStatusCode(), $response->getContent(false));
    }
}
