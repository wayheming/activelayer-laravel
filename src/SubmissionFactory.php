<?php

namespace ActiveLayer\Laravel;

use ActiveLayer\Laravel\Contracts\IpResolver;
use ActiveLayer\Laravel\Exceptions\ActiveLayerException;
use ActiveLayer\Laravel\Signals\SignalsReader;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Builds the request body for a spam check.
 */
class SubmissionFactory
{
    public const TYPES = ['form', 'comment', 'user_registration', 'review'];

    private const MAX_CONTEXT_KEYS = 50;

    /** @var array<string, int> */
    private const LIMITS = [
        'message' => 20000,
        'email' => 255,
        'name' => 255,
        'user_agent' => 255,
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
     * Fill in defaults from the current request and enforce the API limits.
     *
     * @param  array<string, mixed>  $submission
     * @return array<string, mixed>
     */
    public function complete(array $submission, ?Request $request = null): array
    {
        $request ??= $this->currentRequest();

        $type = $submission['data_type'] ?? $this->config->get('activelayer.type', 'form');

        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            throw ActiveLayerException::invalidType(is_scalar($type) ? (string) $type : gettype($type));
        }

        $submission['data_type'] = $type;

        if ($request !== null) {
            $submission['ip'] ??= $this->ipResolver->resolve($request);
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

        if (isset($submission['ip']) && filter_var($submission['ip'], FILTER_VALIDATE_IP) === false) {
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
     * @param  array<array-key, mixed>  $context
     * @return array<array-key, mixed>
     */
    private function context(array $context, ?Request $request): array
    {
        if (! isset($context['form_id']) && $request !== null) {
            $route = $request->route();

            $context['form_id'] = (is_object($route) ? $route->getName() : null) ?? $request->path();
        }

        foreach (['form_id' => 255, 'form_name' => 1000] as $key => $limit) {
            if (isset($context[$key])) {
                $context[$key] = is_scalar($context[$key]) ? mb_substr((string) $context[$key], 0, $limit) : null;
            }
        }

        $context = array_filter($context, static fn (mixed $value): bool => $value !== null && $value !== '');

        return array_slice($context, 0, self::MAX_CONTEXT_KEYS, true);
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
