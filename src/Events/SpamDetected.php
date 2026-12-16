<?php

namespace ActiveLayer\Laravel\Events;

use ActiveLayer\Laravel\Verdict;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched when the API marks a submission as spam.
 */
class SpamDetected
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
