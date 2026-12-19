# Compatibility

The initial `0.1.0` candidate targets PHP 8.3, 8.4, 8.5 and 8.6. Runtime requirements are PHP `^8.3` with cURL, hash and JSON. PDO SQLite is only needed by the inbox example and its tests. The default client needs no framework or third-party HTTP package.

The SDK uses Avatcado API v1. New registries, source statuses, error codes, optional JSON fields and signed event types may appear. Leave a default branch for unknown values. Existing typed fields keep their meaning. A changed required field or wrong type fails decoding.

## What is public

Supported interfaces include `Client`, the documented resource methods and named arguments, models and their public fields, exceptions, HTTP transports, verification and the testing utilities. The `Internal` namespace, methods marked `@internal`, model construction details, test fixtures and tooling are implementation details.

We follow semantic versioning. Before 1.0 breaking changes require a new minor release. After 1.0 they require a major release. Patch releases keep supported signatures and documented behavior compatible. Deprecations include a replacement and migration notes, and remain available for at least one full minor release before removal in the next breaking release. Urgent security changes may require a shorter transition with an advisory.

The first release establishes the public API baseline. Subsequent candidates must be checked against the previous published package. The current supported release line receives security fixes. Run a PHP version still receiving upstream security updates.
