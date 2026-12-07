# bangpound/bloomerang-api-client

A PHP client for the [Bloomerang](https://bloomerang.co) v2 REST API, built on Symfony HttpClient.

It covers what its consumers need, not the whole API. Each feature follows the same small set of conventions, so adding another endpoint means copying a pattern rather than inventing one.

```bash
composer require bangpound/bloomerang-api-client
```

Requires PHP 8.3 or later.

## Usage

### The HTTP client

`OpenApiHttpClient` decorates any Symfony `HttpClientInterface`. It supplies the base URI and `X-API-KEY` header. Given a `RequestValidator`, it also checks every request (method, URL, headers and `json` body) against an OpenAPI spec before sending it.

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
$matches = $transactions->search(customFieldId: 267264, customFieldValue: '48151623');

$emails = (new EmailReader($http))->forConstituents([27989, 6491]);
$people = (new ConstituentReader($http))->search('"donor@example.org"');
```

- **Ids:** `accountId` is the constituent's `Id`, not its `AccountNumber`.
- **Empty filters:** an empty id list or a blank search term makes no request. It never falls back to fetching everything.
- **Transaction filters:** `TransactionReader::search()` takes `null` for an id filter you are not using and `[]` for "none of these"; `[]` makes no request and yields nothing.

### Writing

A transaction PUT **replaces** every designation, so a field left out of the body is destroyed. Build write bodies from the record as read with the translators. They refuse any field they don't recognise rather than drop it.

```php
use Bangpound\Bloomerang\Api\Client;
use Bangpound\Bloomerang\Api\Write\CustomFieldPickTypes;
use Bangpound\Bloomerang\Api\Write\CustomValueTranslator;
use Bangpound\Bloomerang\Api\Write\DesignationTranslator;
use Bangpound\Bloomerang\Api\Write\TransactionTranslator;

$translator = new TransactionTranslator(new DesignationTranslator(
    new CustomValueTranslator((new CustomFieldPickTypes(new Client($http)))->forType('Transaction'))
));

$read = $transactions->byId(985610241);
$body = $translator->translate($read);
$body['Designations'][0]['Note'] = 'Updated';   // index i ⇔ $read['Designations'][i]
$http->request('PUT', 'transaction/{id}', ['vars' => ['id' => $read['Id']], 'json' => $body]);
```

`TransactionWriter` creates transactions. It never retries, and it returns HTTP errors instead of throwing them, so you decide what's worth trying again:

```php
use Bangpound\Bloomerang\Api\Write\TransactionWriter;

$result = (new TransactionWriter($http))->create($body);
$result->createdId();   // the new Id, or null
$result->isRefused();   // a 4xx other than 429: sending it again won't help
$result->status; $result->body;
```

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

Addresses are read per constituent, and written with `AddressWriter`. Nobody has yet checked whether `PUT address/{id}` blanks the fields it isn't sent, so build an update from the address as read with `AddressTranslator`, then change what should change:

```php
use Bangpound\Bloomerang\Api\Read\AddressReader;
use Bangpound\Bloomerang\Api\Write\AddressTranslator;
use Bangpound\Bloomerang\Api\Write\AddressWriter;

foreach ((new AddressReader($http))->forConstituents([27989]) as $address) {
    if ($address['IsPrimary']) {
        $body = (new AddressTranslator())->translate($address);
        $body['Street'] = '12 Sample Row';
        $result = (new AddressWriter($http))->update($address['Id'], $body);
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
