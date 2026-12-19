<?php

declare(strict_types=1);

namespace Avatcado\Resource;

use Avatcado\Internal\Gateway;
use Avatcado\Model\DeliveriesResponse;
use Avatcado\Model\DeliveryResponse;
use Avatcado\Model\WebhookAttemptResponse;
use Avatcado\Model\WebhookConfigResponse;
use Avatcado\Model\WebhookDeletionResponse;

final readonly class Webhooks
{
    /** @internal */
    public function __construct(private Gateway $gateway)
    {
    }

    /** This operation returns the account signing secret. Keep it private. */
    public function getConfig(#[\SensitiveParameter] ?string $requestId = null): WebhookConfigResponse
    {
        return $this->gateway->call(WebhookConfigResponse::class, 'GET', 'webhooks/config', requestId: $requestId);
    }

    /** Omitted enabled defaults to true, including when replacing existing configuration. */
    public function setConfig(
        #[\SensitiveParameter] string $url,
        ?bool $enabled = null,
        #[\SensitiveParameter] ?string $requestId = null,
    ): WebhookConfigResponse {
        if (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new \InvalidArgumentException('Supply an HTTPS webhook URL.');
        }
        return $this->gateway->call(WebhookConfigResponse::class, 'PUT', 'webhooks/config', [
            'url' => $url,
            'enabled' => $enabled,
        ], $requestId);
    }

    public function deleteConfig(#[\SensitiveParameter] ?string $requestId = null): WebhookDeletionResponse
    {
        return $this->gateway->call(
            WebhookDeletionResponse::class,
            'DELETE',
            'webhooks/config',
            requestId: $requestId,
        );
    }

    /** Sends a real callback. Inspect data->success for the receiver's outcome. */
    public function test(#[\SensitiveParameter] ?string $requestId = null): WebhookAttemptResponse
    {
        return $this->gateway->call(WebhookAttemptResponse::class, 'POST', 'webhooks/test', requestId: $requestId);
    }

    /** Filter by success or failed, or omit to list both. */
    public function listDeliveries(
        ?int $limit = null,
        #[\SensitiveParameter] ?string $cursor = null,
        ?string $status = null,
        #[\SensitiveParameter] ?string $requestId = null,
    ): DeliveriesResponse {
        if ($limit !== null && ($limit < 1 || $limit > 50)) {
            throw new \InvalidArgumentException('Delivery limit must be between 1 and 50.');
        }
        if ($status !== null && !in_array($status, ['success', 'failed'], true)) {
            throw new \InvalidArgumentException('Delivery status must be success or failed.');
        }
        return $this->gateway->call(DeliveriesResponse::class, 'GET', 'webhooks/deliveries', [
            'limit' => $limit,
            'cursor' => $cursor === null ? null : self::id($cursor),
            'status' => $status,
        ], $requestId);
    }

    public function getDelivery(
        #[\SensitiveParameter] string $deliveryId,
        #[\SensitiveParameter] ?string $requestId = null,
    ): DeliveryResponse {
        $path = 'webhooks/deliveries/' . self::id($deliveryId);
        return $this->gateway->call(DeliveryResponse::class, 'GET', $path, requestId: $requestId);
    }

    /** Sends another callback. A replay may have a different delivery ID. */
    public function replayDelivery(
        #[\SensitiveParameter] string $deliveryId,
        #[\SensitiveParameter] ?string $requestId = null,
    ): WebhookAttemptResponse {
        $path = 'webhooks/deliveries/' . self::id($deliveryId) . '/replay';
        return $this->gateway->call(WebhookAttemptResponse::class, 'POST', $path, requestId: $requestId);
    }

    private static function id(#[\SensitiveParameter] string $value): string
    {
        if (!preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/i', $value)) {
            throw new \InvalidArgumentException('Expected a delivery UUID.');
        }
        return $value;
    }
}
