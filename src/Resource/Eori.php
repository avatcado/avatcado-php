<?php

declare(strict_types=1);

namespace Avatcado\Resource;

use Avatcado\Internal\Gateway;
use Avatcado\Model\EoriResponse;

final readonly class Eori
{
    /** @internal */
    public function __construct(private Gateway $gateway)
    {
    }

    /** A valid registration can have no public company details. */
    public function validate(
        #[\SensitiveParameter] string $eoriNumber,
        ?bool $cache = null,
        #[\SensitiveParameter] ?string $requestId = null,
    ): EoriResponse {
        return $this->gateway->call(EoriResponse::class, 'GET', 'eori/validate', [
            'eori_number' => $eoriNumber,
            'cache' => $cache,
        ], $requestId);
    }
}
