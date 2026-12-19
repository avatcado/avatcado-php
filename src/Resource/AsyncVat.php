<?php

declare(strict_types=1);

namespace Avatcado\Resource;

use Avatcado\Internal\Gateway;
use Avatcado\Model\AsyncBatchResponse;
use Avatcado\Model\AsyncResponse;

final readonly class AsyncVat
{
    /** @internal */
    public function __construct(private Gateway $gateway)
    {
    }

    /**
     * Submit a job for delivery by webhook. A test API key is rejected.
     * Omit cache and fallback to let the API apply the requester-specific defaults.
     */
    public function validate(
        #[\SensitiveParameter] string $vatNumber,
        #[\SensitiveParameter] ?string $requesterVatNumber = null,
        ?bool $cache = null,
        ?bool $fallback = null,
        #[\SensitiveParameter] ?string $requestId = null,
    ): AsyncResponse {
        return $this->gateway->call(AsyncResponse::class, 'POST', 'validate/async', [
            'vat_number' => $vatNumber,
            'requester_vat_number' => $requesterVatNumber,
            'cache' => $cache,
            'fallback' => $fallback,
        ], $requestId);
    }

    /**
     * Check accepted and rejected before waiting for a callback.
     *
     * @param list<string> $vatNumbers
     */
    public function validateBatch(
        #[\SensitiveParameter] array $vatNumbers,
        #[\SensitiveParameter] ?string $requesterVatNumber = null,
        ?bool $cache = null,
        ?bool $fallback = null,
        #[\SensitiveParameter] ?string $requestId = null,
    ): AsyncBatchResponse {
        Numbers::check($vatNumbers, 1000);
        return $this->gateway->call(AsyncBatchResponse::class, 'POST', 'validate/async/batch', [
            'vat_numbers' => $vatNumbers,
            'requester_vat_number' => $requesterVatNumber,
            'cache' => $cache,
            'fallback' => $fallback,
        ], $requestId);
    }
}
