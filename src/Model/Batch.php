<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Internal\Wire;

readonly class Batch extends Model
{
    /** @var list<BatchSuccess|BatchFailure> */
    public array $results;
    public BatchSummary $summary;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $items = [];
        $succeeded = 0;
        foreach ($wire->objects('results') as $item) {
            if ($item->has('data') === $item->has('error')) {
                throw new UnexpectedResponseException('parse_error');
            }
            if ($item->has('data')) {
                $items[] = new BatchSuccess($item);
                ++$succeeded;
            } else {
                $items[] = new BatchFailure($item);
            }
        }

        $summary = new BatchSummary($wire->object('summary'));
        if (
            $summary->total !== count($items)
            || $summary->succeeded !== $succeeded
            || $summary->failed !== count($items) - $succeeded
        ) {
            throw new UnexpectedResponseException('parse_error');
        }
        $this->results = $items;
        $this->summary = $summary;
    }
}
