<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * A check that has to happen before the monitor's regular turn.
 */
final readonly class NextCheck
{
    public function __construct(
        public int $delay,
        public int $failures = 0,
        public ?Carbon $failingSince = null,
    ) {}
}
