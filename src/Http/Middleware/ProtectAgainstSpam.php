<?php

namespace ActiveLayer\Laravel\Http\Middleware;

use ActiveLayer\Laravel\ActiveLayer;
use ActiveLayer\Laravel\Contracts\SpamResponder;
use Closure;
use Illuminate\Http\Request;

/**
 * Checks the request input for spam before it reaches the route.
 *
 * Usage: activelayer.protect:form,email=email,message=body
 *
 * The first parameter without "=" is the submission type. The others map an
 * API field to an input name; join several inputs with "+" (message=subject+body).
 */
class ProtectAgainstSpam
{
    public const VERDICT_ATTRIBUTE = 'activelayer.verdict';

    public function __construct(
        protected readonly ActiveLayer $activeLayer,
        protected readonly SpamResponder $responder,
    ) {}

    /**
     * Build the middleware string for a route definition.
     *
     * @param  array<string, string|list<string>>  $fields
     */
    public static function using(?string $type = null, array $fields = []): string
    {
        $parameters = $type !== null ? [$type] : [];

        foreach ($fields as $apiField => $inputNames) {
            $parameters[] = $apiField.'='.implode('+', (array) $inputNames);
        }

        return static::class.($parameters === [] ? '' : ':'.implode(',', $parameters));
    }

    /**
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, Closure $next, string ...$parameters): mixed
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        [$type, $fields] = $this->parse($parameters);

        $verdict = $this->activeLayer->checkRequest($request, $fields, $type);

        $request->attributes->set(self::VERDICT_ATTRIBUTE, $verdict);

        if ($verdict->isSpam()) {
            return $this->responder->respond($request, $next, $verdict);
        }

        return $next($request);
    }

    /**
     * @param  array<array-key, string>  $parameters
     * @return array{0: string|null, 1: array<string, string|list<string>>|null}
     */
    protected function parse(array $parameters): array
    {
        $type = null;
        $fields = [];

        foreach ($parameters as $parameter) {
            $parameter = trim($parameter);

            if ($parameter === '') {
                continue;
            }

            if (! str_contains($parameter, '=')) {
                $type = $parameter;

                continue;
            }

            [$apiField, $inputNames] = explode('=', $parameter, 2);

            $names = array_values(array_filter(array_map('trim', explode('+', $inputNames)), static fn (string $name): bool => $name !== ''));

            if ($names !== []) {
                $fields[trim($apiField)] = count($names) === 1 ? $names[0] : $names;
            }
        }

        return [$type, $fields === [] ? null : $fields];
    }
}
