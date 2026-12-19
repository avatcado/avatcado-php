<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class VatRate extends Model
{
    public string $countryCode;
    public string $countryName;
    public string $currency;
    public float $standardRate;
    /** @var list<OtherRate> */
    public array $otherRates;
    public string $updatedAt;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->countryCode = $wire->string('country_code');
        $this->countryName = $wire->string('country_name');
        $this->currency = $wire->string('currency');
        $this->standardRate = $wire->number('standard_rate');
        $this->otherRates = array_map(
            static fn (Wire $row) => new OtherRate($row),
            $wire->objects('other_rates'),
        );
        $this->updatedAt = $wire->string('updated_at');
    }
}
