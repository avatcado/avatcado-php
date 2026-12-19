<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class WebhookDeletion extends Model
{
    public bool $deleted;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->deleted = $wire->bool('deleted');
    }
}
