<?php

namespace Bangpound\Bloomerang\Api\Write;

use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Creates and updates transactions.
 *
 * Adds no retry of its own, but it does not stop the HttpClient it is given from
 * retrying: Symfony's RetryableHttpClient (framework.http_client retry_failed)
 * retries POST on 423, 425, 429, 502 and 503 by default. Give it an HttpClient
 * that does not retry POST, or a retried POST can create a duplicate. A POST that is sent twice can create two
 * transactions, so whether to try again -- after checking for a duplicate --
 * is the caller's decision. An HTTP error comes back as a WriteResult rather than an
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
     * @throws ValidationFailed when the client is an OpenApiHttpClient with a
     *                          validator and the request does not match the
     *                          spec; thrown before anything is sent
     * @throws TransportExceptionInterface when the request never completed; it
     *                                     may or may not have created anything
     */
    public function create(array $body): WriteResult
    {
        return $this->send('POST', 'transaction', [], $body);
    }

    /**
     * Unlike PUT address/{id}, PUT transaction/{id} is not a safe partial
     * update. Bloomerang has no designation-level write: the Designations a
     * body sends replace every designation the transaction had, and a field a
     * designation omits is destroyed (about 61% of real designations carry a
     * RecurringDonationId). After the PUT, each designation's Id,
     * DesignationNumber and AuditTrail change, and sending AuditTrail is
     * refused. Whether a body that omits Designations, or CustomValues,
     * leaves them alone is not measured; until it is, send the whole
     * transaction as read, minus what is read-only, with only the fields you
     * mean to change altered.
     *
     * @param int                  $id   the transaction Id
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
        return $this->send('PUT', 'transaction/{id}', ['id' => $id], $body);
    }

    /**
     * @param array<string, int>   $vars
     * @param array<string, mixed> $body
     */
    private function send(string $method, string $path, array $vars, array $body): WriteResult
    {
        // Only a path with parameters sends "vars": CurlHttpClient and
        // NativeHttpClient refuse the option unless an UriTemplateHttpClient
        // wraps them, and create() has always worked without one.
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
