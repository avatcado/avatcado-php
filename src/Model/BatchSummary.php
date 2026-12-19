<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class BatchSummary extends Model
{
    public int $total;
    public int $succeeded;
    public int $failed;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->total = $wire->int('total');
        $this->succeeded = $wire->int('succeeded');
        $this->failed = $wire->int('failed');
    }
}
