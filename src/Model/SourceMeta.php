<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

readonly class SourceMeta extends Model
{
    public ?string $source;
    public ?string $sourceStatus;
    public ?bool $cached;
    public ?bool $stale;
    public ?string $cachedAt;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->source = $wire->optionalString('source');
        $this->sourceStatus = $wire->optionalString('source_status');
        $this->cached = $wire->optionalBool('cached');
        $this->stale = $wire->optionalBool('stale');
        $this->cachedAt = $wire->optionalString('cached_at');
    }
}
