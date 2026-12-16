<?php

namespace ActiveLayer\Laravel\Events;

use ActiveLayer\Laravel\Verdict;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched after every check, including checks that failed open or were
 * skipped (see Verdict::status()).
 */
class SubmissionChecked
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $submission  The payload sent to the API.
     */
    public function __construct(
        public readonly array $submission,
        public readonly Verdict $verdict,
    ) {}
}
