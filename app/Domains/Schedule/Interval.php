<?php

namespace App\Domains\Schedule;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Félig nyitott időszak [start, end), Europe/Budapest szerinti időpontokkal.
 */
readonly class Interval
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /** A [start, end) időszak teljes hosszában ezen belül van. */
    public function covers(CarbonInterface $start, CarbonInterface $end): bool
    {
        return $this->start->lessThanOrEqualTo($start) && $end->lessThanOrEqualTo($this->end);
    }

    public function overlaps(CarbonInterface $start, CarbonInterface $end): bool
    {
        return $this->start->lessThan($end) && $start->lessThan($this->end);
    }
}
