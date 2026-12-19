<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class Company extends Model
{
    public ?string $name;
    public ?string $address;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->name = $wire->optionalString('name');
        $this->address = $wire->optionalString('address');
    }
}
