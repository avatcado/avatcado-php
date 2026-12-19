<?php

declare(strict_types=1);

namespace Avatcado\Example;

use Avatcado\Webhook\BatchCompleted;
use Avatcado\Webhook\ValidationCompleted;
use Avatcado\Webhook\ValidationFailed;
use Avatcado\Webhook\Verifier;
use PDO;

/** A single-account SQLite inbox. Keep the database outside the web root. */
final readonly class Inbox
{
    private \SensitiveParameterValue $secret;

    public function __construct(private PDO $database, #[\SensitiveParameter] string $secret)
    {
        $this->secret = new \SensitiveParameterValue($secret);
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec(
            'CREATE TABLE IF NOT EXISTS outcomes (
                job TEXT PRIMARY KEY,
                outcome TEXT NOT NULL,
                recorded_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
        );
    }

    /**
     * Return true when a new outcome was recorded.
     * Acknowledge authenticated duplicates and unhandled events without repeating work.
     *
     * @param array<string, string|list<string>> $headers
     */
    public function receive(
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] array $headers,
        ?int $now = null,
    ): bool {
        $secret = $this->secret->getValue();
        $event = Verifier::verify($body, $headers, $secret, now: $now);

        if ($event instanceof BatchCompleted) {
            $key = 'batch:' . $event->data->batchId;
            $outcome = $event->data->summary->failed > 0 ? 'batch_needs_review' : 'batch_complete';
        } elseif ($event instanceof ValidationCompleted || $event instanceof ValidationFailed) {
            $key = 'validation:' . $event->meta->requestId;
            $outcome = match (true) {
                $event instanceof ValidationFailed => 'failed',
                $event->meta->stale !== false || $event->meta->sourceStatus === 'fallback' => 'review',
                $event->data->valid => 'valid',
                default => 'invalid',
            };
        } else {
            return false;
        }

        // One atomic statement records the business outcome and enforces replay protection.
        $insert = $this->database->prepare(
            'INSERT INTO outcomes (job, outcome) VALUES (?, ?) ON CONFLICT (job) DO NOTHING',
        );
        $insert->execute([$key, $outcome]);
        return $insert->rowCount() === 1;
    }
}
