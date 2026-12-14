# bangpound/bloomerang-api-client

A PHP client for the [Bloomerang](https://bloomerang.co) v2 REST API, built on Symfony HttpClient.

It covers what its consumers need, not the whole API. Each feature follows the same small set of conventions, so adding another endpoint means copying a pattern rather than inventing one.

```bash
composer require bangpound/bloomerang-api-client
```

Requires PHP 8.3 or later.

## Usage

### The HTTP client

`OpenApiHttpClient` decorates any Symfony `HttpClientInterface`. For relative URLs it supplies the base URI and the `X-API-KEY` header; it never sends the key to an absolute or scheme-relative URL. Give it an `https` base URI. Given a `RequestValidator`, it also checks every request (method, URL, headers and `json` body) against an OpenAPI spec before sending it.

```php
use Bangpound\Bloomerang\Api\OpenApiHttpClient;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\UriTemplateHttpClient;

$http = new UriTemplateHttpClient(new OpenApiHttpClient(
    HttpClient::create(),
    (new ValidatorBuilder())->fromJsonFile('bloomerang-openapi.json')->getRequestValidator(),
    'https://api.bloomerang.co/v2/',
    $apiKey,
));
```

Bloomerang's published spec is wrong in places, so keep your own patched copy. Responses are not validated.

Path parameters use Symfony's `vars` option (`'transaction/{id}'`), which needs the outer `UriTemplateHttpClient` and a URI-template implementation such as `league/uri` (`composer require league/uri`).

### Reading

Readers page through results for you and yield one record at a time, as decoded arrays.

```php
use Bangpound\Bloomerang\Api\Read\ConstituentReader;
use Bangpound\Bloomerang\Api\Read\EmailReader;
use Bangpound\Bloomerang\Api\Read\TransactionReader;

$transactions = new TransactionReader($http);
foreach ($transactions->search(accountIds: [27989], types: ['Donation'], minAmount: 10.0) as $transaction) {
    // ...
}
$one = $transactions->byId(985610241);

// Find a transaction by a custom field value, e.g. an external system's id.
// Bloomerang matches the whole value (no substrings), but "048151623" and
// "48151623.0" match too. customFieldValue without customFieldId is refused.
$matches = $transactions->search(customFieldId: 267264, customFieldValue: '48151623');

$emails = (new EmailReader($http))->forConstituents([27989, 6491]);
$people = (new ConstituentReader($http))->search('"donor@example.org"');
```

- **Ids:** `accountId` is the constituent's `Id`, not its `AccountNumber`.
- **Empty filters:** an empty id list or a blank search term makes no request. It never falls back to fetching everything.
- **Transaction filters:** `TransactionReader::search()` takes `null` for an id filter you are not using and `[]` for "none of these"; `[]` makes no request and yields nothing.

### Writing

A transaction PUT **replaces** every designation, so a field left out of the body is destroyed. Send the complete body.

`TransactionWriter` creates and updates transactions. It adds no retry of its own (give it an HttpClient that does not retry POST, or a retried POST can create a duplicate), and it returns HTTP errors instead of throwing them, so you decide what's worth trying again:

```php
use Bangpound\Bloomerang\Api\Write\TransactionWriter;

$result = (new TransactionWriter($http))->create($body);
$result->createdId();   // the new Id, or null
$result->isRefused();   // a final 4xx (not 408, 423, 425 or 429, which are transient): sending it again won't help
$result->status; $result->body;
```

`TransactionWriter::update($id, $body)` sends `PUT transaction/{id}` and returns a `WriteResult` the same way. It needs a client wrapped in `UriTemplateHttpClient` (`create()` does not). Because the PUT replaces every designation, build the body from the transaction as read and change only what you mean to. Each designation's `Id`, `DesignationNumber` and `AuditTrail` change after the PUT, and a body that sends `AuditTrail` is refused. Whether a body that leaves out `Designations` or `CustomValues` keeps them has not been measured.

`ConstituentWriter` creates constituents on the same terms. A retried POST can make a duplicate donor, so search before you try again:

```php
use Bangpound\Bloomerang\Api\Write\ConstituentWriter;

$result = (new ConstituentWriter($http))->create([
    'Type' => 'Individual',
    'FirstName' => 'Rana',
    'LastName' => 'Example',
    'PrimaryEmail' => ['Type' => 'Home', 'Value' => 'rana@example.org'],
]);
```

Addresses are read per constituent, and written with `AddressWriter`. `PUT address/{id}` keeps the fields a body leaves out (measured), so an update can send only what changes. `AddressTranslator` turns an address as read into a full body when you want to send it whole. Bloomerang stores State and Country by name (`IL` reads back as `Illinois`), and a constituent's first address becomes primary whatever `IsPrimary` says.

```php
use Bangpound\Bloomerang\Api\Read\AddressReader;
use Bangpound\Bloomerang\Api\Write\AddressTranslator;
use Bangpound\Bloomerang\Api\Write\AddressWriter;

foreach ((new AddressReader($http))->forConstituents([27989]) as $address) {
    if ($address['IsPrimary']) {
        $result = (new AddressWriter($http))->update($address['Id'], ['Street' => '12 Sample Row']);
        // or send the whole address, changed:
        // update($address['Id'], ['Street' => '12 Sample Row'] + (new AddressTranslator())->translate($address));
    }
}
(new AddressWriter($http))->create(['AccountId' => 27989, 'Type' => 'Home', 'Country' => 'US', /* ... */]);
```

## Development

```bash
composer install
composer ci   # validate, lint (php-cs-fixer), analyse (PHPStan level 8), test (PHPUnit)
```

See [AGENTS.md](AGENTS.md) for the conventions and the API behaviour they rest on.

## License

MIT
