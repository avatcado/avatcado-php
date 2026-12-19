<?php

declare(strict_types=1);

namespace Avatcado\Model;

final readonly class RateLimit extends Model
{
    private const HTTP_DATE = 'D, d M Y H:i:s \G\M\T';

    public function __construct(
        public ?int $limit = null,
        public ?int $remaining = null,
        public ?string $reset = null,
        public ?int $burstLimit = null,
        public ?int $burstRemaining = null,
        public ?int $retryAfter = null,
    ) {
    }

    /**
     * @internal
     * @param array<string, string> $headers
     */
    public static function fromHeaders(#[\SensitiveParameter] array $headers): self
    {
        $int = static fn (?string $value): ?int =>
            $value !== null && preg_match('/\A[0-9]{1,18}\z/', $value) === 1 ? (int) $value : null;

        $retry = $headers['retry-after'] ?? null;
        $seconds = $int($retry);
        if ($seconds === null && $retry !== null && preg_match('/\A[0-9]+\z/', $retry)) {
            // Saturate large values instead of retrying before the server allows it.
            $seconds = (int) $retry;
        } elseif ($seconds === null && $retry !== null && !str_contains($retry, "\0")) {
            $date = \DateTimeImmutable::createFromFormat(self::HTTP_DATE, $retry, new \DateTimeZone('GMT'));
            if ($date !== false && $date->format(self::HTTP_DATE) === $retry) {
                $seconds = max(0, $date->getTimestamp() - time());
            }
        }

        return new self(
            $int($headers['x-ratelimit-limit'] ?? null),
            $int($headers['x-ratelimit-remaining'] ?? null),
            $headers['x-ratelimit-reset'] ?? null,
            $int($headers['x-burst-limit'] ?? null),
            $int($headers['x-burst-remaining'] ?? null),
            $seconds,
        );
    }
}
