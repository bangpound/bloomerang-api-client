<?php

namespace Bangpound\Bloomerang\Api\Write;

use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Creates constituents.
 *
 * Adds no retry of its own, but it does not stop the HttpClient it is given from
 * retrying: Symfony's RetryableHttpClient (framework.http_client retry_failed)
 * retries POST on 423, 425, 429, 502 and 503 by default. Give it an HttpClient
 * that does not retry POST, or a retried POST can create a duplicate. A POST that is sent twice can create two
 * constituents, a duplicate donor, so whether to try again -- after searching for the one
 * that may already have been created -- is the caller's decision. Deciding
 * whether a new constituent is needed at all is also the caller's. An HTTP
 * error comes back as a WriteResult rather than an exception, with the body,
 * so the caller can tell a refusal from a hiccup.
 */
final readonly class ConstituentWriter
{
    public function __construct(private HttpClientInterface $client)
    {
    }

    /**
     * @param array<string, mixed> $body a POST /constituent body; sent with the
     *                                   json option, so OpenApiHttpClient
     *                                   validates it
     *
     * @throws ValidationFailed when the client is an OpenApiHttpClient with a
     *                          validator and the request does not match the
     *                          spec; thrown before anything is sent
     * @throws TransportExceptionInterface when the request never completed; it
     *                                     may or may not have created anything
     */
    public function create(array $body): WriteResult
    {
        $response = $this->client->request('POST', 'constituent', ['json' => $body]);

        // getContent(false) neither throws on an error status nor leaves the
        // response unchecked for its destructor to throw.
        return new WriteResult($response->getStatusCode(), $response->getContent(false));
    }
}
