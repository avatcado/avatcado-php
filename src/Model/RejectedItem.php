<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class RejectedItem extends Model
{
    public string $vatNumber;
    public ItemError $error;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->vatNumber = $wire->string('vat_number');
        $this->error = new ItemError($wire->object('error'));
    }
}
