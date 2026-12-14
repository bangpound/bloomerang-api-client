<?php

namespace Bangpound\Bloomerang\Api\Write;

use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Creates and updates addresses.
 *
 * Whether a changed address should overwrite an existing one or be added
 * beside it is the caller's rule. Adds no retry of its own, but it does not stop
 * the HttpClient it is given from retrying: Symfony's RetryableHttpClient
 * (framework.http_client retry_failed) retries POST on 423, 425, 429, 502 and
 * 503 by default. Give it an HttpClient that does not retry POST, or a retried
 * POST can create a duplicate address. An HTTP error comes back as a
 * WriteResult rather than an exception, with the body, so the caller can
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
     * Measured against production (2026-12-13): Bloomerang stores State and
     * Country by name, so "IL" and "US" read back as "Illinois" and "United
     * States" (with StateAbbreviation and CountryCode alongside); compare on
     * those when matching an address you sent. A constituent's first address
     * becomes primary even when sent with IsPrimary false.
     *
     * @param array<string, mixed> $body a POST /address body. The spec requires
     *                                   only Type and Country; AccountId is
     *                                   needed in practice to attach the
     *                                   address to a constituent (not
     *                                   measured). Sent with the json option,
     *                                   so OpenApiHttpClient validates it
     *
     * @throws ValidationFailed when the client is an OpenApiHttpClient with a
     *                          validator and the request does not match the
     *                          spec; thrown before anything is sent
     * @throws TransportExceptionInterface when the request never completed; it
     *                                     may or may not have created anything
     */
    public function create(array $body): WriteResult
    {
        return $this->send('POST', 'address', [], $body);
    }

    /**
     * PUT address/{id} changes only the fields sent. Measured against
     * production (2026-12-13, one throwaway address on a test constituent):
     * a body of only {"Street": ...} changed Street and left Type, City,
     * State, PostalCode, Country, IsPrimary, IsBad and AccountId as they
     * were. So a partial body is safe; sending a field as null or "" was not
     * measured, so don't rely on either to clear a field.
     *
     * @param int                  $id   the address Id
     * @param array<string, mixed> $body sent with the json option, so
     *                                   OpenApiHttpClient validates it
     *
     * @throws ValidationFailed when the client is an OpenApiHttpClient with a
     *                          validator and the request does not match the
     *                          spec; thrown before anything is sent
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
        // Only a path with parameters sends "vars": CurlHttpClient and
        // NativeHttpClient refuse the option unless an UriTemplateHttpClient
        // wraps them, and create() should not need one.
        $options = ['json' => $body];
        if ([] !== $vars) {
            $options['vars'] = $vars;
        }
        $response = $this->client->request($method, $path, $options);

        // getContent(false) neither throws on an error status nor leaves the
        // response unchecked for its destructor to throw.
        return new WriteResult($response->getStatusCode(), $response->getContent(false));
    }
}
