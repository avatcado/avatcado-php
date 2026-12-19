<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class ItemError extends Model
{
    public string $code;
    public string $message;
    public ?string $vatNumber;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire, #[\SensitiveParameter] ?string $vatNumber = null)
    {
        $this->code = $wire->string('code');
        $this->message = $wire->string('message');
        $this->vatNumber = $wire->optionalString('vat_number') ?? $vatNumber;
    }
}
