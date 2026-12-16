<?php

namespace ActiveLayer\Laravel\Responders;

use ActiveLayer\Laravel\Signals\SignalFields;
use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Http\Request;

/**
 * Redirects back with an error and the old input. Requests that expect JSON
 * get a 422 in Laravel's validation error format.
 */
class RedirectBackResponder extends Responder
{
    public function respond(Request $request, Closure $next, Verdict $verdict): mixed
    {
        if ($request->expectsJson()) {
            return $this->unprocessableJson();
        }

        return redirect()->back()
            ->withInput($request->except([...SignalFields::names(), 'password', 'password_confirmation']))
            ->withErrors([$this->errorKey() => $this->message()]);
    }
}
