<?php

declare(strict_types=1);

namespace Avatcado;

use Avatcado\Http\CurlTransport;
use Avatcado\Http\Transport;
use Avatcado\Internal\Gateway;
use Avatcado\Internal\Redacts;
use Avatcado\Model\EoriResponse;
use Avatcado\Model\VatResponse;
use Avatcado\Resource\AsyncVat;
use Avatcado\Resource\Eori;
use Avatcado\Resource\Rates;
use Avatcado\Resource\Vat;
use Avatcado\Resource\Webhooks;

/** Create one instance per account and reuse it across operations. Durations are in seconds. */
final readonly class Client implements \JsonSerializable
{
    use Redacts;

    public Vat $vat;
    public Eori $eori;
    public Rates $rates;
    public AsyncVat $asyncVat;
    public Webhooks $webhooks;
    private ?bool $testKey;

    /**
     * @param string|null $apiKey Uses AVATCADO_API_KEY when omitted.
     * @param float $timeout Maximum time for each HTTP attempt.
     * @param float|null $totalTimeout Limit for the complete operation, including backoff.
     * @param int $maxRetries Additional attempts for safe transient failures.
     * @param float $maxRetryDelay Longer server delays return the original failure immediately.
     * @param (\Closure(): bool)|null $cancelled Return true to stop the operation.
     */
    public function __construct(
        #[\SensitiveParameter] ?string $apiKey = null,
        ?Transport $transport = null,
        #[\SensitiveParameter] string $baseUrl = 'https://api.avatcado.com',
        float $timeout = 30.0,
        ?float $totalTimeout = null,
        int $maxRetries = 0,
        float $maxRetryDelay = 60.0,
        ?\Closure $cancelled = null,
    ) {
        $apiKey ??= getenv('AVATCADO_API_KEY') ?: '';
        if (!preg_match('/\A[\x21-\x7e]+\z/', $apiKey)) {
            throw new \InvalidArgumentException('Set AVATCADO_API_KEY or pass a nonempty key without whitespace.');
        }
        if (
            !is_finite($timeout) || $timeout <= 0 || $timeout > 86400
            || ($totalTimeout !== null && (!is_finite($totalTimeout) || $totalTimeout <= 0))
            || $maxRetries < 0 || $maxRetries > 10
            || !is_finite($maxRetryDelay) || $maxRetryDelay < 0 || $maxRetryDelay > 86400
        ) {
            throw new \InvalidArgumentException('Check the request timeout, total timeout and retry settings.');
        }
        $parts = parse_url($baseUrl);
        if (
            !is_array($parts) || !isset($parts['host'], $parts['scheme'])
            || !filter_var($baseUrl, FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\\\\]/', $baseUrl)
            || array_intersect(['pass', 'user', 'query', 'fragment'], array_keys($parts)) !== []
            || ($parts['scheme'] !== 'https'
                && ($parts['scheme'] !== 'http' || !in_array($parts['host'], ['127.0.0.1', '[::1]'], true)))
        ) {
            throw new \InvalidArgumentException('Use an HTTPS base URL or a numeric loopback URL.');
        }

        $this->testKey = match (true) {
            preg_match('/\A(?:avat|vtly)_test_.+\z/', $apiKey) === 1 => true,
            preg_match('/\A(?:avat|vtly)_live_.+\z/', $apiKey) === 1 => false,
            default => null,
        };
        $gateway = new Gateway(
            new \SensitiveParameterValue($apiKey),
            $transport ?? new CurlTransport(),
            rtrim($baseUrl, '/'),
            $timeout,
            $totalTimeout,
            $maxRetries,
            $maxRetryDelay,
            $cancelled,
        );
        $this->vat = new Vat($gateway);
        $this->eori = new Eori($gateway);
        $this->rates = new Rates($gateway);
        $this->asyncVat = new AsyncVat($gateway);
        $this->webhooks = new Webhooks($gateway);
    }

    /**
     * Check the evidence for one VAT, GST or EORI answer from this client without another request.
     * Pass the submitted number. Set allowCache to false when only a live answer is acceptable.
     */
    public function registrationStatus(
        #[\SensitiveParameter] string $number,
        #[\SensitiveParameter] VatResponse|EoriResponse $answer,
        bool $allowCache = true,
    ): RegistrationStatus {
        $meta = $answer->meta;
        if ($this->testKey === true || $meta->mode === 'test' || $meta->source === 'test') {
            return RegistrationStatus::Simulated;
        }
        $fresh = match ($meta->sourceStatus) {
            'live' => $meta->cached === false && $meta->cachedAt === null,
            'cached' => $allowCache && $meta->cached === true && trim($meta->cachedAt ?? '') !== '',
            default => false,
        };
        if (
            $this->testKey !== false || $meta->mode !== null || !$fresh || $meta->stale !== false
            || trim($meta->requestId) === '' || trim($answer->data->requestedAt) === ''
        ) {
            return RegistrationStatus::Review;
        }

        if ($answer instanceof VatResponse) {
            $expected = VatFormat::normalize($number);
            $prefix = substr($expected, 0, 2);
            $source = match ($prefix) {
                'GB' => 'hmrc',
                'CH' => 'bfs',
                'AU' => 'abr',
                'NO' => 'brreg',
                default => 'vies',
            };
            $matches = VatFormat::check($number) === FormatStatus::Recognized
                && $answer->data->vatNumber === $expected
                && ($answer->data->countryCode === $prefix
                    || ($prefix === 'CH' && $answer->data->countryCode === 'LI'));
        } else {
            $expected = EoriFormat::normalize($number);
            $prefix = substr($expected, 0, 2);
            $source = $prefix === 'GB' ? 'hmrc' : 'ec_eos';
            $matches = EoriFormat::check($number) === FormatStatus::Recognized
                && $answer->data->eoriNumber === $expected && $answer->data->countryCode === $prefix;
        }
        if (!$matches || $meta->source !== $source) {
            return RegistrationStatus::Review;
        }
        return $answer->data->valid ? RegistrationStatus::Registered : RegistrationStatus::Unregistered;
    }
}
