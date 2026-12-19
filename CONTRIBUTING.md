# Contributing

Use PHP 8.3 or later and Composer 2. Development also needs PDO SQLite, ZIP, DOM, XMLWriter and mbstring. Do not configure API keys for tests.

```sh
composer install --no-scripts --no-plugins
composer validate --strict
composer check
php examples/demo.php
sh scripts/verify.sh 0.1.0
```

`composer check` runs PHPUnit, PHPStan at its highest level, PSR-12 linting and a disposable loopback HTTP server. The server verifies the real cURL transport, including redirects and time limits. Run `vendor/bin/phpcbf --standard=PSR12 src examples tests scripts` to apply mechanical fixes.

Write a failing test before changing behavior. Include both API success and failure cases. Keep fixtures synthetic and offline. All 53 cases and five signed callbacks in `tests/fixtures/contract-v1.json` are versioned together. Coordinate contract updates before replacing the corpus. Never weaken a failed assertion to accept a changed wire format without reviewing the API change.

## Verify the package

`sh scripts/verify.sh 0.1.0` builds a Composer ZIP outside the source tree, checks its contents, installs it in an empty consumer without Packagist, exercises the full contract and the demo, and checks that broken archives and empty fixtures fail. It prints the temporary folder and SHA-256 digest. Add `--frameworks` to install public Laravel and Symfony container dependencies in a second project and exercise the same ZIP there.

Public CI verifies candidates using synthetic data and read-only repository access. It has no upload step or deployment credentials. The optional loopback consumer requires a dedicated test broker. With `run.php` copied from `scripts/gateway.php`, `contract.json` from the fixtures and `vendor/autoload.php` in a clean consumer, set `AVATCADO_BASE_URL` to the broker's numeric loopback URL and port. The runner issues all 53 operations concurrently and verifies five signed callbacks. It rejects missing configuration and external targets.

## Release policy

A successful public check is only one part of release acceptance. Before promotion, an independent protected process must verify the exact artifact digest, candidate revision and intended staging revision. It must compare the public API with the most recent published package when one exists. After publication install from Packagist and repeat the clean consumer and protected checks. Stop promotion on failure. Do not replace an immutable release.

For security reports, use [the private reporting process](SECURITY.md).
