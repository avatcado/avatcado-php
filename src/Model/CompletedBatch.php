<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class CompletedBatch extends Batch
{
    public string $batchId;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        parent::__construct($wire);
        $this->batchId = $wire->string('batch_id');
    }
}
