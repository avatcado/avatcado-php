<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class EoriValidation extends Model
{
    public bool $valid;
    public string $eoriNumber;
    public string $countryCode;
    public ?Company $company;
    public string $requestedAt;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->valid = $wire->bool('valid');
        $this->eoriNumber = $wire->string('eori_number');
        $this->countryCode = $wire->string('country_code');
        $this->company = $wire->value('company') === null ? null : new Company($wire->object('company'));
        $this->requestedAt = $wire->string('requested_at');
    }
}
