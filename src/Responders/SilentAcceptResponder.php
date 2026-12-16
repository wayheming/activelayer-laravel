<?php

namespace ActiveLayer\Laravel\Responders;

use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pretends the submission was accepted without running the route, so a bot
 * gets no hint that it was caught.
 */
class SilentAcceptResponder extends Responder
{
    public function respond(Request $request, Closure $next, Verdict $verdict): mixed
    {
        if ($request->expectsJson()) {
            return new Response('', 204);
        }

        return redirect()->back();
    }
}
