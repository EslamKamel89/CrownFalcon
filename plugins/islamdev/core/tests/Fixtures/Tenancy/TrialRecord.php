<?php

declare(strict_types=1);

namespace Tests\Trial;

use DateTimeImmutable;

/** Materialized local record. Monetary values never pass through a float. */
final readonly class TrialRecord
{
    /**
     * @param  int  $id  Local record key.
     * @param  string  $title  Screen label.
     * @param  string  $amount  Exact four-place decimal.
     * @param  ?DateTimeImmutable  $due  Optional calendar date.
     * @param  int  $choiceId  Local association.
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $amount,
        public ?DateTimeImmutable $due,
        public int $choiceId,
    ) {}
}
