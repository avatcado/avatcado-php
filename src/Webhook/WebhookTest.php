<?php

declare(strict_types=1);

namespace Avatcado\Webhook;

use Avatcado\Internal\Wire;
use Avatcado\Model\TestMessage;

final readonly class WebhookTest extends WebhookEvent
{
    public TestMessage $data;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, #[\SensitiveParameter] ?string $deliveryId)
    {
        parent::__construct($body, $deliveryId);
        $this->data = new TestMessage($body->object('data'));
    }
}
