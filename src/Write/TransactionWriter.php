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
     * A partial body is safe if it either leaves out Designations or sends
     * every designation, each with its Id and Amount. Measured against
     * production (2026-12-14, throwaway records on a test constituent:
     * donations, a recurring donation and its payment, a pledge and its
     * payment, each designation with a custom value):
     *
     * - A body without Designations (only {"Date": ...}) changed only Date;
     *   every designation and its CustomValues were kept.
     * - Designations replaces the set: a designation left out of the array
     *   is deleted, and the Amounts sent must add up to the transaction's
     *   Amount, or the PUT is refused (400, ErrorCode 1802) and nothing
     *   changes.
     * - A designation sent with its Id is merged: every field it leaves out
     *   is kept. {Id, Amount, AcknowledgementStatus} changed only
     *   AcknowledgementStatus, and kept Fund, Type, CustomValues, Id,
     *   DesignationNumber, RecurringDonationId, PledgeId and
     *   AcknowledgementInteractionIds. The recurring donation or pledge a
     *   payment belongs to was unchanged, and so was a recurring donation's
     *   schedule when its own designation was sent this way.
     * - A designation sent without an Id is a new one: it got a new Id and
     *   DesignationNumber, AcknowledgementStatus went back to "No", and its
     *   CustomValues were lost.
     * - AcknowledgementInteractionIds can be set only in a body that also
     *   sends AcknowledgementStatus "Yes" for that designation, even when it
     *   is already "Yes" (else 400, ErrorCode 1803). Sending [] clears it.
     * - AcknowledgementStatus null is refused (400, ErrorCode 302);
     *   CustomValues [] is ignored, not a way to clear them; sending
     *   AuditTrail is refused (400, ErrorCode 2).
     *
     * Not measured: designations with soft credits (none in a sample of 200
     * recent designations).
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
