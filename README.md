# Avatcado for PHP

<img src="https://www.avatcado.com/logo-512.png" width="64" height="64" alt="" />

[![CI](https://github.com/avatcado/avatcado-php/actions/workflows/ci.yml/badge.svg)](https://github.com/avatcado/avatcado-php/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.3%20to%208.6-777BB4)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

Validate VAT, GST and EORI numbers, look up VAT rates, submit batch jobs and verify signed webhooks. PHP 8.3 or later and the cURL, JSON and hash extensions are required. The default transport has no Composer dependencies.

**Release status** · The first Packagist release is in preparation. This checkout and reviewed Composer archives are available for local evaluation. See [compatibility](COMPATIBILITY.md) and [changes](CHANGELOG.md).

## Start offline

Run these commands from a checkout. The demo needs PDO SQLite and uses synthetic responses. It sends no requests.

```sh
composer install
php examples/demo.php
```

The [checkout example](examples/Checkout.php) separates confirmed registrations, negative results, malformed numbers and outages. Its [SQLite inbox](examples/Inbox.php) records the first authenticated outcome for each job and ignores repeated deliveries.

```php
<?php

require 'vendor/autoload.php';

use Avatcado\Client;
use Avatcado\Testing\FakeTransport;

$http = (new FakeTransport())->vat('DE000000000', valid: false);
$client = new Client('avat_test_local', $http);
$result = $client->vat->validate('DE000000000');

echo $result->data->valid ? 'Simulated positive' : 'Simulated negative';
$http->assertDone();
```

## Check syntax without a key

Call `Avatcado\VatFormat::check('DE123')` or `Avatcado\EoriFormat::check('NL111111111')` without constructing a client. Each returns a `FormatStatus` enum. `Recognized` means the input matches a supported format, `Malformed` indicates a syntax or checksum error, and `Unsupported` indicates an unrecognized country prefix. Only an explicit API request can establish registration status. These helpers apply local rules for the 32 VAT and GST prefixes, including the Swiss, Norwegian and Australian checksums, and the separate EORI rules.

## Install in another project

To evaluate a local checkout, register it in the **consumer** project. Adjust the path to your checkout.

```sh
composer config repositories.avatcado path /absolute/path/to/avatcado-php
composer require avatcado/avatcado:@dev
```

After the first Packagist release, the installation command will be `composer require avatcado/avatcado:^0.1`. The package uses PSR-4 autoloading.

## Make a test request

Create a test key in the [dashboard](https://www.avatcado.com/dashboard). Set `AVATCADO_API_KEY` in your server environment. Keep keys out of browser code, logs, source control and support tickets. The SDK reads that variable when you omit the constructor key. Explicit keys allow different accounts in the same process.

Run `php examples/first_request.php` from the checkout. This example requires a test key and makes one network request. In application code, use the same flow.

```php
<?php

require 'vendor/autoload.php';

use Avatcado\Client;
use Avatcado\Exception\UpstreamException;
use Avatcado\Exception\ValidationException;

$client = new Client(timeout: 5, totalTimeout: 8);

try {
    $result = $client->vat->validate('DE111111111', requestId: 'checkout-example');
    echo $result->data->valid ? 'Simulated positive' : 'Simulated negative';
} catch (ValidationException $error) {
    echo 'Check the number format';
} catch (UpstreamException $error) {
    echo 'Registry unavailable. Try again later.';
}
```

`DE111111111` is valid in test mode. Try `DE000000000` for a completed negative answer, `DE123` for a format error, `DE999999999` for an outage and `DE222222222` for a valid registration without public company details. See [test mode and the API reference](https://docs.avatcado.com).

## Understand a result

Every response has typed `data`, `meta` and `rateLimit` properties. Use `raw()` to inspect new JSON fields before an SDK update. Treat raw data as sensitive. Debug and JSON representations intentionally redact these objects. Select the fields your application needs explicitly.

For a registration decision, pass the submitted number and the single VAT, GST or EORI response to the same client. This check is local. The [checkout example](examples/Checkout.php) also covers outages and format errors.

```php
$result = $client->vat->validate($number, cache: false, fallback: false);
$status = $client->registrationStatus($number, $result, allowCache: false);
echo $status->value;
```

`RegistrationStatus::Registered` and `Unregistered` require a live key, matching number and country, the expected primary source and consistent freshness flags. By default, a primary result inside the API's cache window is eligible. Set `allowCache: false` to require a live result. `Simulated` identifies a test key or test reply. `Review` covers mismatches, missing evidence, stale answers, national fallback and unknown sources. Neither of the last two outcomes should approve or deny a registration.

- A completed result with `valid === false` is different from an exception. Company details can be missing on a valid result. A negative result can still have company information.
- Read `meta->source`, `sourceStatus`, `stale`, `cached` and `cachedAt` together. A cached result served during an outage can be stale. A national register can answer with `sourceStatus === 'fallback'`. A fresh VIES consultation uses source `vies` and status `live`.
- The API normally allows cache and fallback. Providing `requesterVatNumber` disables both defaults. Omit a flag or pass `null` to preserve the server default. Explicit `true` and `false` are sent unchanged. The SDK only returns a `consultationNumber` when supplied by the registry.
- EORI results carry `eoriNumber` and their own metadata. No VAT consultation number is inferred for an EORI check.
- Pass a non-sensitive `requestId` to any call to set `X-Request-Id`. It is a tracing identifier. The server may return a different value in `meta->requestId`. A queued job has a separate `data->requestId` or `data->batchId`.

## Operations

All examples below use a configured `$client`. Amounts on VAT rates are percentages. Rates include `standardRate`, `otherRates`, `currency` and `updatedAt`.

| Method | Result |
| --- | --- |
| `$client->vat->validate('AU51824753556')` | GST or VAT registration |
| `$client->eori->validate('NL111111111', cache: false)` | Customs registration |
| `$client->rates->list()` | List of VAT rates |
| `$client->rates->get('NL')` | One country's rates |
| `$client->vat->validateBatch($numbers)` | Ordered results and summary for 1 to 50 numbers |
| `$client->asyncVat->validate($number)` | Pending job for webhook delivery |
| `$client->asyncVat->validateBatch($numbers)` | Accepted and rejected items with an optional batch ID |
| `$client->webhooks->getConfig()` | Account endpoint and private signing secret |
| `$client->webhooks->setConfig($url, enabled: false)` | Saved configuration. Omitting `enabled` enables the endpoint |
| `$client->webhooks->deleteConfig()` | Deletion confirmation |
| `$client->webhooks->test()` | Actual receiver outcome |
| `$client->webhooks->listDeliveries(limit: 20, status: 'failed')` | Page of delivery summaries |
| `$client->webhooks->getDelivery($id)` | Stored headers, request payload and receiver response |
| `$client->webhooks->replayDelivery($id)` | Outcome of a new delivery attempt |

Synchronous batches retain repeated numbers and input order. The `succeeded` count includes completed negative answers. Handle each failure independently.

```php
$batch = $client->vat->validateBatch(
    ['DE111111111', 'DE000000000', 'DE999999999'],
    requesterVatNumber: 'NL111111111B01',
    cache: false,
    fallback: false,
);
foreach ($batch->data->results as $item) {
    if ($item instanceof Avatcado\Model\BatchFailure) {
        echo 'Check incomplete';
        continue;
    }
    echo $item->data->valid ? 'Positive result' : 'Negative result';
}
```

Async validation means server-side work with webhook delivery. It needs a live key, an eligible account and an enabled endpoint. Test keys are rejected. Pro accepts up to 200 entries and Business up to 1,000 per async batch. Inspect `accepted` and `rejected` immediately. If everything is rejected, `batchId` is null and no callback will arrive. The eventual signed batch summary covers accepted entries only.

## Receive and replay webhooks

**Webhook administration changes the account even with a test key.** Test and replay operations send callbacks. Inspect `data->success`, `statusCode` and `durationMs` even after HTTP 200. For delivery pages, pass `data->nextCursor` as `cursor` until it is null. Limits range from 1 to 50. Supported status filters are `success` and `failed`.

Pass the exact HTTP request bytes, headers and private signing secret to the verifier. A PHP string preserves bytes. Do this before JSON decoding, whitespace changes or any business action.

```php
use Avatcado\Exception\WebhookVerificationException;
use Avatcado\Webhook\ValidationCompleted;
use Avatcado\Webhook\Verifier;

$secret = getenv('AVATCADO_WEBHOOK_SECRET');
if (!$secret) {
    throw new RuntimeException('Configure the webhook signing secret.');
}
try {
    $body = file_get_contents('php://input', length: 2 * 1024 * 1024 + 1);
    if ($body === false) {
        http_response_code(400);
        return;
    }
    $event = Verifier::verify($body, getallheaders(), $secret);
} catch (WebhookVerificationException) {
    http_response_code(400);
    return;
}

if ($event instanceof ValidationCompleted) {
    $jobId = $event->meta->requestId;
    $valid = $event->data->valid;
    // Record the result once using the signed job ID.
}
http_response_code(204);
```

The verifier accepts ordinary or PSR-7 headers, authenticates the timestamp and body with HMAC-SHA256 and checks a five-minute tolerance in both directions. Keep clocks synchronized. Typed events cover `ValidationCompleted`, `ValidationFailed`, `BatchCompleted` and `WebhookTest`. Ignore a signed `UnknownEvent` until your application supports it. Legacy Vatly headers work during migration. Conflicting header values fail verification.

The verifier rejects bodies above 2 MiB. You can shorten the tolerance with `tolerance: 60` or require an exact timestamp with `tolerance: 0`. Every header family present must include a complete signature and timestamp.

The delivery ID is unsigned and can change on replay. Deduplicate using the signed job or batch ID in the scope of the account. Store the outcome atomically before acknowledging it. The [inbox](examples/Inbox.php) shows how to do this. A stored delivery payload may have different JSON formatting. Verify the original incoming bytes.

## Failures and retries

Catch `Avatcado\Exception\AvatcadoException` for all SDK failures. Each exposes `errorCode`, `statusCode` (zero for a local failure), `requestId`, `docsUrl` and `rateLimit`. Invalid local settings raise `InvalidArgumentException`. Never log raw request URLs, headers, responses, signing secrets or customer identifiers.

| Exception | Suggested handling |
| --- | --- |
| `ValidationException` | Inspect the code for malformed input or missing configuration |
| `AuthenticationException`, `ForbiddenException` | Check credentials, test mode and plan access |
| `NotFoundException` | Check the account, country or delivery identifier |
| `RateLimitException` | Check `plan`, `limit`, `resetsAt`, `upgradeUrl` and `rateLimit->retryAfter` |
| `UpstreamException`, `NetworkException`, `TimeoutException` | Leave the check pending and investigate availability |
| `CancelledException` | Respect caller cancellation |
| `UnexpectedResponseException` | Treat this as a protocol failure |
| `WebhookVerificationException` | Reject the event before processing |

`rateLimit` includes nullable `limit`, `remaining`, `reset`, `burstLimit`, `burstRemaining` and `retryAfter` in seconds. `maxRetries` defaults to zero. Opt in with `new Client(timeout: 3, totalTimeout: 8, maxRetries: 1, maxRetryDelay: 2)`. The per-attempt timeout defaults to 30 seconds. The optional total budget includes delays. A cancellation closure such as `cancelled: fn () => $job->isCancelled()` is polled during cURL transfers, before and after sending and during backoff.

Only reads retry transport failures, timeouts and HTTP 502, 503 or 504. All methods can retry a confirmed HTTP 429 `burst_limit_exceeded` before dispatch. A complete error and request ID are required. The client honors `Retry-After` and returns the original error for repeated or malformed delays, or a delay beyond the configured maximum or remaining budget. With no delay header it uses exponential backoff with jitter. Monthly quota errors and ambiguous write failures are never retried. Reconcile uncertain outcomes before resubmitting work. A request ID does not guarantee idempotency.

The bundled transports read at most 8 MiB of response data plus one chunk. Oversized successes raise `UnexpectedResponseException`. An interrupted or oversized HTTP error keeps its status and retry headers. A PSR-18 client may buffer the response before the SDK receives it, so configure its own limits as well.

## Inject HTTP and test locally

Pass your own `Avatcado\Http\Transport` as `transport`. Each attempt receives a request with its remaining timeout, headers, body and `isCancelled()`. Disable redirects and extra retries in the underlying client. The default cURL transport refuses redirects. Override `baseUrl` only for a trusted HTTPS endpoint or a numeric loopback server.

To reuse an existing PSR-18 client, supply PSR-17 request and stream factories.

```php
$transport = new Avatcado\Http\Psr18Transport($psrClient, $requestFactory, $streamFactory);
$client = new Avatcado\Client(transport: $transport);
```

Configure the PSR-18 client's own timeouts. Its interface cannot interrupt an in-flight call. The SDK still checks the deadline and cancellation on return.

`FakeTransport` provides `vat()`, `error()`, `respond()`, `fail()`, `requests()` and `assertDone()`. Each queued outcome is consumed once. An unexpected call fails locally. Use one fake per test.

See [contributing](CONTRIBUTING.md) to run the contract suite and clean installation checks. Report vulnerabilities through [the security policy](SECURITY.md).
