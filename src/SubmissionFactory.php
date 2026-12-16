<?php

namespace ActiveLayer\Laravel;

use ActiveLayer\Laravel\Contracts\IpResolver;
use ActiveLayer\Laravel\Exceptions\ActiveLayerException;
use ActiveLayer\Laravel\Signals\SignalsReader;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Builds the request body for a spam check.
 */
class SubmissionFactory
{
    public const TYPES = ['form', 'comment', 'user_registration', 'review'];

    /**
     * The top-level fields of the API request. Anything else is dropped.
     */
    public const FIELDS = ['data_type', 'message', 'email', 'name', 'ip', 'user_agent', 'website_url', 'timestamp', 'context'];

    private const MAX_CONTEXT_KEYS = 50;

    private const MAX_CONTEXT_VALUE_LENGTH = 500;

    /** @var array<string, int> */
    private const LIMITS = [
        'message' => 20000,
        'email' => 255,
        'name' => 255,
        'user_agent' => 255,
    ];

    /**
     * Context entries the API expects as strings, with their length limits.
     *
     * @var array<string, int>
     */
    private const CONTEXT_STRINGS = [
        'form_id' => 255,
        'form_name' => 1000,
        'post_id' => 255,
        'post_title' => 1000,
        'post_url' => 2000,
        'post_type' => 255,
        'comment_type' => 255,
        'site_url' => 2000,
    ];

    /**
     * Context entries the API expects as arrays, with their element limits.
     *
     * @var array<string, int|null>
     */
    private const CONTEXT_ARRAYS = [
        'environment_signals' => null,
        'behavioral_signals' => null,
        'honeypot_signals' => 20,
        'signal_integrity' => 10,
    ];

    public function __construct(
        private readonly Container $container,
        private readonly Config $config,
        private readonly IpResolver $ipResolver,
        private readonly SignalsReader $signals,
    ) {}

    /**
     * Build a submission from form input.
     *
     * Only the mapped inputs and the signal fields are read. Every other
     * input, such as a password or a token, is left out.
     *
     * @param  array<array-key, mixed>  $input  The submitted input, including the signal fields.
     * @param  array<string, string|list<string>>|null  $fields  API field => input name(s). Null uses the config map.
     * @param  array<string, mixed>  $context  Extra context entries, for example form_id.
     * @return array<string, mixed>
     */
    public function make(array $input, ?array $fields = null, ?string $type = null, array $context = [], ?Request $request = null): array
    {
        $submission = ['data_type' => $type ?? $this->config->get('activelayer.type', 'form')];

        foreach ($fields ?? (array) $this->config->get('activelayer.fields', []) as $apiField => $inputNames) {
            $value = $this->value($input, $inputNames);

            if ($value !== null) {
                $submission[$apiField] = $value;
            }
        }

        $submission['context'] = array_merge($this->signals->context($input), $context);

        return $this->complete($submission, $request);
    }

    /**
     * Reduce a submission to the API contract, fill in defaults from the
     * current request and enforce the API limits.
     *
     * @param  array<array-key, mixed>  $submission
     * @return array<string, mixed>
     */
    public function complete(array $submission, ?Request $request = null): array
    {
        $request ??= $this->currentRequest();

        // Never forward keys the API does not know, whatever the caller passed.
        $submission = array_intersect_key($submission, array_flip(self::FIELDS));

        $type = $submission['data_type'] ?? $this->config->get('activelayer.type', 'form');

        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            throw ActiveLayerException::invalidType(is_scalar($type) ? (string) $type : gettype($type));
        }

        $submission['data_type'] = $type;

        if ($request !== null) {
            $submission['ip'] ??= $this->resolveIp($request);
            $submission['user_agent'] ??= $request->userAgent();
        }

        $submission['website_url'] ??= $this->config->get('activelayer.website_url') ?: $this->config->get('app.url');
        $submission['timestamp'] ??= Carbon::now()->getTimestamp();

        foreach (self::LIMITS as $field => $limit) {
            if (isset($submission[$field])) {
                $submission[$field] = is_scalar($submission[$field])
                    ? mb_substr((string) $submission[$field], 0, $limit)
                    : null;
            }
        }

        if (isset($submission['ip']) && ! $this->isIp($submission['ip'])) {
            $submission['ip'] = null;
        }

        if (isset($submission['website_url']) && (
            ! is_string($submission['website_url'])
            || strlen($submission['website_url']) > 500
            || filter_var($submission['website_url'], FILTER_VALIDATE_URL) === false
        )) {
            $submission['website_url'] = null;
        }

        $submission['timestamp'] = is_numeric($submission['timestamp']) ? max(0, (int) $submission['timestamp']) : null;

        $context = $this->context(is_array($submission['context'] ?? null) ? $submission['context'] : [], $request);

        unset($submission['context']);

        $submission = array_filter($submission, static fn (mixed $value): bool => $value !== null && $value !== '');

        if ($context !== []) {
            $submission['context'] = $context;
        }

        return $submission;
    }

    /**
     * The visitor's IP from the configured resolver. A resolver that returns
     * nothing usable falls back to Request::ip().
     */
    private function resolveIp(Request $request): ?string
    {
        $ip = $this->ipResolver->resolve($request);

        return $this->isIp($ip) ? $ip : $request->ip();
    }

    private function isIp(mixed $value): bool
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Normalize the context to the types and limits of the API schema.
     *
     * @param  array<array-key, mixed>  $context
     * @return array<array-key, mixed>
     */
    private function context(array $context, ?Request $request): array
    {
        if (! isset($context['form_id']) && $request !== null) {
            $context['form_id'] = $this->formId($request);
        }

        $clean = [];

        foreach ($context as $key => $value) {
            $value = $this->contextValue((string) $key, $value);

            if ($value !== null && $value !== '' && $value !== []) {
                $clean[$key] = $value;
            }
        }

        return array_slice($clean, 0, self::MAX_CONTEXT_KEYS, true);
    }

    private function contextValue(string $key, mixed $value): mixed
    {
        if (array_key_exists($key, self::CONTEXT_STRINGS)) {
            return is_scalar($value) ? mb_substr($this->stringify($value), 0, self::CONTEXT_STRINGS[$key]) : null;
        }

        if (array_key_exists($key, self::CONTEXT_ARRAYS)) {
            if (! is_array($value)) {
                return null;
            }

            $limit = self::CONTEXT_ARRAYS[$key];
            $value = $limit === null ? $value : array_slice($value, 0, $limit, true);

            if ($key === 'signal_integrity') {
                $value = array_filter(
                    array_map(fn (mixed $state): ?string => is_scalar($state) ? mb_substr($this->stringify($state), 0, 20) : null, $value),
                    static fn (?string $state): bool => $state !== null,
                );
            }

            return $value;
        }

        if ($key === 'signals_stripped') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        return match (true) {
            is_string($value) => mb_substr($value, 0, self::MAX_CONTEXT_VALUE_LENGTH),
            is_int($value), is_float($value), is_bool($value) => $value,
            is_array($value) => array_slice($value, 0, self::MAX_CONTEXT_VALUE_LENGTH, true),
            default => null,
        };
    }

    private function stringify(bool|float|int|string $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    /**
     * Identify the form by its route name, or else by the route's URI
     * template ("invites/{token}"). The resolved path is never used: it can
     * carry a secret such as an invite or a reset token.
     */
    private function formId(Request $request): ?string
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            return null;
        }

        return $route->getName() ?? $route->uri();
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @param  string|list<string>  $names
     */
    private function value(array $input, string|array $names): ?string
    {
        $parts = [];

        foreach ((array) $names as $name) {
            $value = Arr::get($input, $name);

            if (is_array($value)) {
                $value = implode("\n", array_filter(Arr::flatten($value), 'is_scalar'));
            }

            if (is_scalar($value) && trim((string) $value) !== '') {
                $parts[] = trim((string) $value);
            }
        }

        return $parts === [] ? null : implode("\n", $parts);
    }

    /**
     * The request being handled, or null outside of an HTTP request (queue
     * workers, commands), where the IP and user agent must be passed in.
     */
    private function currentRequest(): ?Request
    {
        if (! $this->container->bound('request')) {
            return null;
        }

        $app = $this->container;

        if ($app instanceof Application
            && $app->runningInConsole()
            && ! $app->runningUnitTests()) {
            return null;
        }

        return $this->container->make(Request::class);
    }
}
