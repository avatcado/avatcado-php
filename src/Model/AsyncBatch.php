<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class AsyncBatch extends Model
{
    public ?string $batchId;
    public string $status;
    public int $total;
    public int $accepted;
    /** @var list<RejectedItem> */
    public array $rejected;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->batchId = $wire->optionalString('batch_id');
        $this->status = $wire->string('status');
        $this->total = $wire->int('total');
        $this->accepted = $wire->int('accepted');
        $this->rejected = array_map(
            static fn (Wire $row) => new RejectedItem($row),
            $wire->objects('rejected'),
        );
        if (
            $this->total !== $this->accepted + count($this->rejected)
            || ($this->accepted > 0) !== ($this->batchId !== null && $this->batchId !== '')
        ) {
            throw new \Avatcado\Exception\UnexpectedResponseException('parse_error');
        }
    }
}
