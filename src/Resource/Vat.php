<?php

declare(strict_types=1);

namespace Avatcado\Resource;

use Avatcado\Internal\Gateway;
use Avatcado\Model\BatchResponse;
use Avatcado\Model\VatResponse;

final readonly class Vat
{
    /** @internal */
    public function __construct(private Gateway $gateway)
    {
    }

    /**
     * Validate a VAT or GST number. A completed check may return valid=false.
     * Omit cache and fallback to let the API apply the requester-specific defaults.
     */
    public function validate(
        #[\SensitiveParameter] string $vatNumber,
        #[\SensitiveParameter] ?string $requesterVatNumber = null,
        ?bool $cache = null,
        ?bool $fallback = null,
        #[\SensitiveParameter] ?string $requestId = null,
    ): VatResponse {
        return $this->gateway->call(VatResponse::class, 'GET', 'validate', [
            'vat_number' => $vatNumber,
            'requester_vat_number' => $requesterVatNumber,
            'cache' => $cache,
            'fallback' => $fallback,
        ], $requestId);
    }

    /**
     * Results retain input order and repeated numbers. Inspect each item separately.
     *
     * @param list<string> $vatNumbers
     */
    public function validateBatch(
        #[\SensitiveParameter] array $vatNumbers,
        #[\SensitiveParameter] ?string $requesterVatNumber = null,
        ?bool $cache = null,
        ?bool $fallback = null,
        #[\SensitiveParameter] ?string $requestId = null,
    ): BatchResponse {
        Numbers::check($vatNumbers, 50);
        return $this->gateway->call(BatchResponse::class, 'POST', 'validate/batch', [
            'vat_numbers' => $vatNumbers,
            'requester_vat_number' => $requesterVatNumber,
            'cache' => $cache,
            'fallback' => $fallback,
        ], $requestId);
    }
}
