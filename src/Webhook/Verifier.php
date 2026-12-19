<?php

declare(strict_types=1);

namespace Avatcado\Webhook;

use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Exception\WebhookVerificationException;
use Avatcado\Internal\Wire;

final class Verifier
{
    /**
     * Authenticate the exact bytes received before reading any JSON fields.
     * Only the timestamp and body are signed. A delivery ID is a diagnostic hint.
     *
     * @param array<string, string|list<string>> $headers HTTP or PSR-7 header values.
     * @param int $tolerance Maximum clock difference in seconds in either direction.
     * @param int|null $now Unix seconds for deterministic tests.
     * @throws WebhookVerificationException
     */
    public static function verify(
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] array $headers,
        #[\SensitiveParameter] string $secret,
        int $tolerance = 300,
        ?int $now = null,
    ): ValidationCompleted|ValidationFailed|BatchCompleted|WebhookTest|UnknownEvent {
        if (trim($secret) === '' || $tolerance < 0 || $tolerance > 300) {
            throw new \InvalidArgumentException('Use a signing secret and a tolerance of 0 to 300 seconds.');
        }
        if (strlen($body) > 2 * 1024 * 1024) {
            throw new WebhookVerificationException('invalid_webhook_payload');
        }
        $fields = self::headers($headers);
        $timestamp = $fields['timestamp'] ?? '';
        $signature = $fields['signature'] ?? '';
        if (
            !preg_match('/\A(?:0|[1-9][0-9]{0,11})\z/', $timestamp)
            || !preg_match('/\Asha256=[a-f0-9]{64}\z/', $signature)
        ) {
            throw new WebhookVerificationException('invalid_webhook_signature');
        }
        if (abs(($now ?? time()) - (int) $timestamp) > $tolerance) {
            throw new WebhookVerificationException('expired_webhook');
        }
        $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        if (!hash_equals($expected, $signature)) {
            throw new WebhookVerificationException('invalid_webhook_signature');
        }

        try {
            $wire = Wire::decode($body);
            $event = $wire->string('event');
            if (isset($fields['event']) && $fields['event'] !== $event) {
                throw new WebhookVerificationException('invalid_webhook_signature');
            }
            $id = $fields['delivery-id'] ?? null;
            return match ($event) {
                'validation.completed' => new ValidationCompleted($wire, $id),
                'validation.failed' => new ValidationFailed($wire, $id),
                'batch.completed' => new BatchCompleted($wire, $id),
                'test' => new WebhookTest($wire, $id),
                default => new UnknownEvent($wire, $id),
            };
        } catch (UnexpectedResponseException) {
            throw new WebhookVerificationException('invalid_webhook_payload');
        }
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return array<string, string>
     */
    private static function headers(#[\SensitiveParameter] array $headers): array
    {
        $groups = ['avatcado' => [], 'vatly' => []];
        $name = '/\Ax-(avatcado|vatly)-(timestamp|signature|event|delivery-id)\z/';
        foreach ($headers as $key => $value) {
            if (!is_string($key) || !preg_match($name, strtolower($key), $parts)) {
                continue;
            }
            [, $prefix, $field] = $parts;
            if (is_array($value) && array_keys($value) === [0]) {
                $value = $value[0];
            }
            if (!is_string($value) || strpbrk($value, ",\r\n") !== false || isset($groups[$prefix][$field])) {
                throw new WebhookVerificationException('invalid_webhook_signature');
            }
            $groups[$prefix][$field] = $value;
        }
        $current = $groups['avatcado'];
        $legacy = $groups['vatly'];
        foreach ($groups as $group) {
            if ($group !== [] && !isset($group['signature'], $group['timestamp'])) {
                throw new WebhookVerificationException('invalid_webhook_signature');
            }
        }
        foreach ($current as $key => $value) {
            if (isset($legacy[$key]) && $legacy[$key] !== $value) {
                throw new WebhookVerificationException('invalid_webhook_signature');
            }
        }
        return $current + $legacy;
    }
}
