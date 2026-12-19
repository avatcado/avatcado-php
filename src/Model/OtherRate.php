<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class OtherRate extends Model
{
    public float $rate;
    public string $type;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->rate = $wire->number('rate');
        $this->type = $wire->string('type');
    }
}
