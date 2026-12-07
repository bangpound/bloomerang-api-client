<?php

namespace Bangpound\Bloomerang\Api;

use League\OpenAPIValidation\PSR7\RequestValidator;
use Nyholm\Psr7\Request;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\Exception\InvalidArgumentException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\HttpClientTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Decorates a Symfony HttpClientInterface for the Bloomerang API.
 *
 * Supplies, for a RELATIVE url only: the base URI, `Accept: application/json`
 * and the `X-API-KEY` header. An absolute url, or a request carrying its own
 * `base_uri` option, gets none of them, so the key is never attached to a host
 * the caller chose; a scheme-relative url ("//host/path") names a host too,
 * so it is refused. A null base URI or token is simply not supplied. The key is
 * sent to whatever base URI this class is given, so that must be https.
 *
 * Only when constructed with a RequestValidator is each request (method, URL,
 * headers, `json`/`body`) validated against the OpenAPI spec before it is sent;
 * a failure throws League\OpenAPIValidation\PSR7\Exception\ValidationFailed
 * and nothing reaches the decorated client. Without a validator the defaults
 * above are applied and the request is sent unchecked.
 *
 * URI-template `vars` must already be expanded: this class parses the URL
 * itself and does not expand templates. It therefore sits INSIDE Symfony's
 * UriTemplateHttpClient, which expands first and then calls this client:
 * `new UriTemplateHttpClient(new OpenApiHttpClient(...))`. The reverse order
 * hands this class a literal `{id}`.
 */
class OpenApiHttpClient implements HttpClientInterface, ResetInterface
{
    use DecoratorTrait, HttpClientTrait {
        DecoratorTrait::withOptions insteadof HttpClientTrait;
    }

    /**
     * There is deliberately no $responseValidator.
     *
     * One used to be accepted here and was never referenced in the body, so it
     * validated nothing while looking as though it did. Validating RESPONSES
     * cannot be turned on without evidence that Bloomerang's live responses
     * actually match its published spec, and that evidence can only come from
     * real traffic. Given how wrong the spec turned out to be about requests --
     * see request() below -- assuming it is right about responses would break
     * every read. Add it back when someone has captured real responses and
     * checked them.
     */
    public function __construct(
        ?HttpClientInterface               $client = null,
        private readonly ?RequestValidator $requestValidator = null,
        private readonly ?string           $baseUri = null,
        #[\SensitiveParameter]
        private readonly ?string           $apiToken = null,
    ) {
        $this->client = $client ?? HttpClient::create();
    }

    /** @param array<string, mixed> $options */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        // $options stays as the caller gave it. The merged copy holds the API
        // key, and a reassigned parameter would sit in this frame's trace args
        // (zend.exception_ignore_args=0) for any exception thrown below.
        $sendOptions = $options;
        $parsed = self::parseUrl($url, $options['query'] ?? []);

        if (\is_string($sendOptions['base_uri'] ?? null)) {
            $sendOptions['base_uri'] = self::parseUrl($sendOptions['base_uri']);
        }

        try {
            $absolute = implode('', self::resolveUrl($parsed, $sendOptions['base_uri'] ?? null));
        } catch (InvalidArgumentException $e) {
            // A scheme-relative URL ("//host/path") lands here too, because it
            // has no scheme, but it names its own host and keeps that host when
            // resolved against the base URI (RFC 3986 5.2.2). Refuse it, so the
            // key cannot follow it there.
            if (null !== $parsed['authority']) {
                throw $e;
            }

            // Relative URL and no caller-supplied base_uri: only now do the
            // defaults, including the key, apply.
            $sendOptions = self::mergeDefaultOptions($sendOptions, $this->defaultOptions(), true);
            if (\is_string($sendOptions['base_uri'] ?? null)) {
                $sendOptions['base_uri'] = self::parseUrl($sendOptions['base_uri']);
            }
            try {
                $absolute = implode('', self::resolveUrl($parsed, $sendOptions['base_uri'] ?? null));
            } catch (InvalidArgumentException) {
                if ($this->requestValidator) {
                    throw $e;
                }

                // No base URI to apply and nothing to validate: leave the URL
                // for the decorated client, which may have its own base.
                return $this->client->request($method, $url, $sendOptions);
            }
        }

        $this->requestValidator?->validate($this->toPsrRequest($method, $absolute, $sendOptions));

        return $this->client->request($method, $absolute, $sendOptions);
    }

    /** @return array<string, mixed> */
    private function defaultOptions(): array
    {
        $defaults = ['headers' => ['Accept' => 'application/json']];
        if (null !== $this->baseUri) {
            $defaults['base_uri'] = $this->baseUri;
        }
        if (null !== $this->apiToken) {
            $defaults['headers']['X-API-KEY'] = $this->apiToken;
        }

        return $defaults;
    }

    /**
     * Builds the PSR-7 request the validator inspects.
     *
     * This has to reproduce what Symfony's client will actually send, not just
     * the method and URL. The previous version passed neither headers nor body,
     * which made validation impossible rather than merely weak: the spec marks
     * Content-Type required on every write, so PUT and POST failed on a missing
     * header before their bodies were ever looked at.
     *
     * The `json` option is the important one. Callers of this client use `json`
     * exclusively and never `body`, so reading only `body` would hand the
     * validator a null payload for every write and validate nothing that
     * matters. Symfony serialises `json` and sets Content-Type itself, further
     * down than this decorator can see, so both are reproduced here.
     *
     * @param array<string, mixed> $options
     */
    private function toPsrRequest(string $method, string $url, array $options): Request
    {
        $headers = [];
        foreach ($options['headers'] ?? [] as $name => $value) {
            // Symfony accepts both ['Name' => 'value'] and ['Name: value'].
            if (\is_int($name) && \is_string($value) && str_contains($value, ':')) {
                [$name, $value] = explode(':', $value, 2);
                $value = ltrim($value);
            }
            $headers[$name] = $value;
        }

        $body = $options['body'] ?? null;

        if (isset($options['json'])) {
            $body = json_encode($options['json'], \JSON_THROW_ON_ERROR);
            $headers['Content-Type'] ??= 'application/json';
        }

        return new Request($method, $url, $headers, \is_string($body) ? $body : null);
    }
}
