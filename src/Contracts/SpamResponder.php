<?php

namespace ActiveLayer\Laravel\Contracts;

use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Http\Request;

interface SpamResponder
{
    /**
     * Build the response for a submission that was detected as spam.
     *
     * @param  Closure(Request): mixed  $next
     */
    public function respond(Request $request, Closure $next, Verdict $verdict): mixed;
}
