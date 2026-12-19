<?php

declare(strict_types=1);

namespace Avatcado\Webhook;

use Avatcado\Internal\Wire;
use Avatcado\Model\Model;

abstract readonly class WebhookEvent extends Model
{
    public string $event;
    public string $createdAt;

    /** @internal */
    protected function __construct(
        #[\SensitiveParameter] private Wire $body,
        #[\SensitiveParameter] public ?string $deliveryId,
    ) {
        $this->event = $body->string('event');
        $this->createdAt = $body->string('created_at');
    }

    /** @return array<array-key, mixed> */
    final public function raw(): array
    {
        return $this->body->raw();
    }
}
