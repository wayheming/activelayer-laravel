<?php

namespace ActiveLayer\Laravel\Responders;

use ActiveLayer\Laravel\Contracts\SpamResponder;
use Illuminate\Http\JsonResponse;

abstract class Responder implements SpamResponder
{
    protected function errorKey(): string
    {
        return (string) config('activelayer.error_key', 'spam');
    }

    protected function message(): string
    {
        return (string) trans('activelayer::validation.spam');
    }

    protected function unprocessableJson(): JsonResponse
    {
        return new JsonResponse([
            'message' => $this->message(),
            'errors' => [$this->errorKey() => [$this->message()]],
        ], 422);
    }
}
