# Changelog

## Unreleased

- Prevented repeat submissions when a burst refusal has inconsistent body lengths or conflicting request IDs.
- Preserved known HTTP refusals and retry delays when injected transports report interrupted reads.

## 0.1.0

Initial PHP client with typed VAT, GST, EORI, rates, batch and asynchronous validation, account webhook management and delivery inspection. Includes local VAT, GST and EORI format checks, raw-body signature verification, cURL and PSR-18 transports, scoped retries, cancellation, offline fakes and checkout and inbox examples.

- Use `Client::registrationStatus` for individual VAT, GST and EORI decisions. It distinguishes simulated and unconfirmed results without altering raw API responses.
- Malformed or repeated retry delays stop retries. HTTP refusals keep their status when the body transfer fails. Writes require a complete burst rejection to retry.
- The bundled transports cap response bodies at 8 MiB. Webhook verification accepts up to 2 MiB and a tolerance from 0 to 300 seconds. Supply complete signature and timestamp pairs during header migration.
