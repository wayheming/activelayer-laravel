<?php

namespace ActiveLayer\Laravel\Responders;

use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Always answers with a 422 Unprocessable Content.
 */
class UnprocessableResponder extends Responder
{
    public function respond(Request $request, Closure $next, Verdict $verdict): mixed
    {
        if ($request->expectsJson()) {
            return $this->unprocessableJson();
        }

        return new Response($this->message(), 422);
    }
}
