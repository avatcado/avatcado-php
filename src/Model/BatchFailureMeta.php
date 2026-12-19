<?php

declare(strict_types=1);

namespace Avatcado\Model;

final readonly class BatchFailureMeta extends Model
{
    /** @internal */
    public function __construct(#[\SensitiveParameter] public string $vatNumber)
    {
    }
}
