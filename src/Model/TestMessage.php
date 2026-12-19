<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class TestMessage extends Model
{
    public string $message;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->message = $wire->string('message');
    }
}
