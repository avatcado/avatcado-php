<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class DeliveryPage extends Model
{
    /** @var list<Delivery> */
    public array $deliveries;
    public bool $hasMore;
    public ?string $nextCursor;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->deliveries = array_map(
            static fn (Wire $row) => new Delivery($row),
            $wire->objects('deliveries'),
        );
        $this->hasMore = $wire->bool('has_more');
        $this->nextCursor = $this->hasMore && $this->deliveries !== []
            ? $this->deliveries[array_key_last($this->deliveries)]->id
            : null;
    }
}
