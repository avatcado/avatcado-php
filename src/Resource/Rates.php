<?php

declare(strict_types=1);

namespace Avatcado\Resource;

use Avatcado\Internal\Gateway;
use Avatcado\Model\RateResponse;
use Avatcado\Model\RatesResponse;

final readonly class Rates
{
    /** @internal */
    public function __construct(private Gateway $gateway)
    {
    }

    public function list(#[\SensitiveParameter] ?string $requestId = null): RatesResponse
    {
        return $this->gateway->call(RatesResponse::class, 'GET', 'rates', requestId: $requestId);
    }

    public function get(
        #[\SensitiveParameter] string $countryCode,
        #[\SensitiveParameter] ?string $requestId = null,
    ): RateResponse {
        if (!preg_match('/\A[a-zA-Z]{2}\z/', $countryCode)) {
            throw new \InvalidArgumentException('Expected a two-letter country code.');
        }
        $path = 'rates/' . strtoupper($countryCode);
        return $this->gateway->call(RateResponse::class, 'GET', $path, requestId: $requestId);
    }
}
