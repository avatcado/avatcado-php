<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class WebhookConfig extends Model
{
    public string $url;
    public string $signingSecret;
    public bool $enabled;
    public string $createdAt;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->url = $wire->string('url');
        $this->signingSecret = $wire->string('signing_secret');
        $this->enabled = $wire->bool('enabled');
        $this->createdAt = $wire->string('created_at');
    }
}
