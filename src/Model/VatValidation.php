<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class VatValidation extends Model
{
    public bool $valid;
    public string $vatNumber;
    public string $countryCode;
    public ?Company $company;
    public ?string $consultationNumber;
    public string $requestedAt;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->valid = $wire->bool('valid');
        $this->vatNumber = $wire->string('vat_number');
        $this->countryCode = $wire->string('country_code');
        $this->company = $wire->value('company') === null ? null : new Company($wire->object('company'));
        $this->consultationNumber = $wire->optionalString('consultation_number');
        $this->requestedAt = $wire->string('requested_at');
    }
}
