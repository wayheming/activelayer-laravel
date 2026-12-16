<?php

namespace ActiveLayer\Laravel;

use ActiveLayer\Laravel\Events\SpamDetected;
use ActiveLayer\Laravel\Events\SubmissionChecked;
use ActiveLayer\Laravel\Exceptions\ActiveLayerException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Log\LogManager;
use Throwable;

/**
 * The ActiveLayer API client.
 */
class ActiveLayer
{
    public function __construct(
        protected readonly HttpFactory $http,
        protected readonly Config $config,
        protected readonly Dispatcher $events,
        protected readonly LogManager $log,
        protected readonly SubmissionFactory $submissions,
    ) {}

    /**
     * Check a submission for spam.
     *
     * Accepts the API fields: data_type, message, email, name, ip, user_agent,
     * website_url, timestamp and context. The IP, user agent, website URL and
     * timestamp default to the current request.
     *
     * @param  array<string, mixed>  $submission
     */
    public function check(array $submission): Verdict
    {
        $payload = $this->submissions->complete($submission);

        $verdict = $this->resolveVerdict($payload);

        $this->events->dispatch(new SubmissionChecked($payload, $verdict));

        if ($verdict->isSpam()) {
            $this->events->dispatch(new SpamDetected($payload, $verdict));
        }

        return $verdict;
    }

    /**
     * Check form input, mapping input names to API fields and reading the
     * client-signal fields into the context.
     *
     * @param  array<array-key, mixed>  $input
     * @param  array<string, string|list<string>>|null  $fields  API field => input name(s). Null uses the config map.
     * @param  array<string, mixed>  $context
     */
    public function checkInput(array $input, ?array $fields = null, ?string $type = null, array $context = [], ?Request $request = null): Verdict
    {
        return $this->check($this->submissions->make($input, $fields, $type, $context, $request));
    }

    /**
     * Check the input of an HTTP request.
     *
     * @param  array<string, string|list<string>>|null  $fields
     * @param  array<string, mixed>  $context
     */
    public function checkRequest(Request $request, ?array $fields = null, ?string $type = null, array $context = []): Verdict
    {
        return $this->checkInput($request->all(), $fields, $type, $context, $request);
    }

    /**
     * Correct a verdict: tell the API whether the detection really was spam.
     */
    public function feedback(string $detectionId, bool $isSpam): bool
    {
        if ($detectionId === '' || ! $this->isConfigured()) {
            return false;
        }

        try {
            $response = $this->request()->post('feedback', [
                'detection_id' => $detectionId,
                'is_spam' => $isSpam,
            ]);

            if ($response->successful()) {
                return true;
            }

            $this->logFailure('feedback', 'HTTP '.$response->status());
        } catch (Throwable $exception) {
            $this->logFailure('feedback', $exception::class);
        }

        return false;
    }

    /**
     * Check that the configured API key is accepted.
     */
    public function verify(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            return $this->request()->get('verify')->successful();
        } catch (Throwable $exception) {
            $this->logFailure('verify', $exception::class);

            return false;
        }
    }

    public function isConfigured(): bool
    {
        $key = $this->config->get('activelayer.key');

        return is_string($key) && $key !== '';
    }

    public function isEnabled(): bool
    {
        return (bool) $this->config->get('activelayer.enabled', true);
    }

    public function submissions(): SubmissionFactory
    {
        return $this->submissions;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function resolveVerdict(array $payload): Verdict
    {
        if (! $this->isEnabled()) {
            return Verdict::skipped('disabled');
        }

        if (! $this->isConfigured()) {
            $this->logFailure('check', 'no API key configured');

            return Verdict::skipped('missing_key');
        }

        $endpoint = $payload['data_type'] === 'comment' ? 'check-comment' : 'check';

        try {
            $response = $this->request()->post($endpoint, $payload);
        } catch (Throwable $exception) {
            return $this->fail($endpoint, $exception::class, $exception);
        }

        if (! $response->successful()) {
            return $this->fail($endpoint, 'HTTP '.$response->status());
        }

        $body = $response->json();

        // Anything but a JSON boolean is not a verdict. Treat it as a failure,
        // so the fail_open setting decides what happens.
        if (! is_array($body) || ! is_bool($body['is_spam'] ?? null)) {
            return $this->fail($endpoint, 'unexpected response body');
        }

        return Verdict::fromResponse($body);
    }

    protected function request(): PendingRequest
    {
        $request = $this->http
            ->baseUrl(rtrim((string) $this->config->get('activelayer.base_url'), '/'))
            ->withToken((string) $this->config->get('activelayer.key'))
            ->acceptJson()
            ->asJson()
            ->withUserAgent('activelayer-laravel')
            ->timeout((float) $this->config->get('activelayer.timeout', 2.0))
            ->connectTimeout((float) $this->config->get('activelayer.connect_timeout', 2.0));

        $retries = (int) $this->config->get('activelayer.retries', 0);

        if ($retries > 0) {
            $request->retry($retries + 1, (int) $this->config->get('activelayer.retry_delay', 100), throw: false);
        }

        return $request;
    }

    protected function fail(string $endpoint, string $reason, ?Throwable $exception = null): Verdict
    {
        $this->logFailure($endpoint, $reason);

        if (! $this->config->get('activelayer.fail_open', true)) {
            throw ActiveLayerException::requestFailed($reason, $exception);
        }

        return Verdict::failOpen($reason);
    }

    /**
     * Log an API failure. Submission data is never logged.
     */
    protected function logFailure(string $endpoint, string $reason): void
    {
        try {
            $channel = $this->config->get('activelayer.log_channel');

            $this->log->channel(is_string($channel) && $channel !== '' ? $channel : null)->warning(
                'ActiveLayer request failed.',
                ['endpoint' => $endpoint, 'reason' => $reason, 'fail_open' => (bool) $this->config->get('activelayer.fail_open', true)],
            );
        } catch (Throwable) {
            // Logging must never break a form submission.
        }
    }
}
