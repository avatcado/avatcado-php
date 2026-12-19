<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class FailedValidation extends Model
{
    public string $vatNumber;
    public ?string $requesterVatNumber;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->vatNumber = $wire->string('vat_number');
        $this->requesterVatNumber = $wire->optionalString('requester_vat_number');
    }
}
