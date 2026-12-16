<?php

namespace ActiveLayer\Laravel\Responders;

use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Handles spam like a failed validation: Laravel redirects back with the
 * error and the old input, or answers with a 422 for requests that expect
 * JSON.
 *
 * The redirect is built by the application's exception handler, so the
 * inputs in its "dontFlash" list (passwords by default) are never flashed
 * to the session.
 */
class RedirectBackResponder extends Responder
{
    public function respond(Request $request, Closure $next, Verdict $verdict): mixed
    {
        throw ValidationException::withMessages([$this->errorKey() => $this->message()]);
    }
}
