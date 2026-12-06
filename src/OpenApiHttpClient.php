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
        private readonly ?string           $apiToken = null,
    ) {
        $this->client = $client ?? HttpClient::create();
    }

    /** @param array<string, mixed> $options */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        if ($this->requestValidator) {
            $url = self::parseUrl($url, $options['query'] ?? []);

            if (\is_string($options['base_uri'] ?? null)) {
                $options['base_uri'] = self::parseUrl($options['base_uri']);
            }

            try {
                $url = implode('', self::resolveUrl($url, $options['base_uri'] ?? null));
            } catch (InvalidArgumentException $e) {
                $defaultOptions = [
                    'base_uri' => $this->baseUri,
                    'headers' => [
                        'Accept' => 'application/json',
                        'X-API-KEY' => $this->apiToken,
                    ]
                ];
                $options = self::mergeDefaultOptions($options, $defaultOptions, true);
                if (\is_string($options['base_uri'] ?? null)) {
                    $options['base_uri'] = self::parseUrl($options['base_uri']);
                }
                $url = implode('', self::resolveUrl($url, $options['base_uri'] ?? null));
            }
            $this->requestValidator->validate($this->toPsrRequest($method, $url, $options));
        }
        return $this->client->request($method, $url, $options);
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
