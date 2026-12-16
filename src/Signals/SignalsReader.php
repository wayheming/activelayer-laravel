<?php

namespace ActiveLayer\Laravel\Signals;

use Illuminate\Contracts\Config\Repository as Config;

/**
 * Reads the client-signal form fields into API context entries.
 */
class SignalsReader
{
    private const MAX_DEPTH = 6;

    private const MAX_NODES = 2000;

    private const MAX_STRING_LENGTH = 1000;

    private const MAX_KEY_LENGTH = 100;

    private const MAX_HONEYPOT_LENGTH = 255;

    private const MAX_AGE_MS = 3600 * 1000;

    /**
     * How far a browser clock may run ahead of the server. One window for
     * every collector, the same as in the client-signals script.
     */
    private const CLOCK_SKEW_MS = 5000;

    public function __construct(
        private readonly Config $config,
        private readonly Collectors $collectors,
    ) {}

    /**
     * Build the signal entries of the request context from submitted input.
     *
     * Only collectors that are in use are read and reported. For those, the
     * integrity report says what arrived: "ok" (a usable payload), "empty"
     * (the field arrived blank, as when no script ran), "invalid" (a payload
     * arrived but was discarded) or "absent" (the field is missing). The
     * honeypot reports "present" or "absent".
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, mixed>
     */
    public function context(array $input): array
    {
        $fields = $this->collectors->fields();

        if ($fields === []) {
            return [];
        }

        $rendered = array_intersect_key($input, array_flip($fields)) !== [];

        // A form without the Blade component posts none of the fields. That is
        // not evidence of tampering unless the app says every form has them.
        if (! $rendered && ! $this->config->get('activelayer.signals.required', false)) {
            return [];
        }

        $context = [];
        $integrity = [];

        foreach ([Collectors::ENVIRONMENT => 'environment_signals', Collectors::BEHAVIORAL => 'behavioral_signals'] as $collector => $contextKey) {
            if (! isset($fields[$collector])) {
                continue;
            }

            $name = $fields[$collector];

            if (! array_key_exists($name, $input)) {
                $integrity[$collector] = 'absent';

                continue;
            }

            if ($this->isBlank($input[$name])) {
                $integrity[$collector] = 'empty';

                continue;
            }

            $payload = $this->decode($input[$name]);

            // The state follows what is actually sent: a payload that was
            // malformed, too large, reduced to nothing or stale is not "ok".
            if ($payload === [] || ! $this->isFresh($collector, $payload)) {
                $integrity[$collector] = 'invalid';

                continue;
            }

            $context[$contextKey] = $payload;
            $integrity[$collector] = 'ok';
        }

        if (isset($fields[Collectors::HONEYPOT])) {
            $present = array_key_exists(SignalFields::HONEYPOT, $input);

            if ($present) {
                $context['honeypot_signals'] = $this->honeypot($input[SignalFields::HONEYPOT]);
            }

            $integrity[Collectors::HONEYPOT] = $present ? 'present' : 'absent';
        }

        $context['signal_integrity'] = $integrity;

        return $context;
    }

    /**
     * Remove the signal fields from input, for example before storing it.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    public function strip(array $input): array
    {
        return array_diff_key($input, array_flip(SignalFields::names()));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(mixed $value): array
    {
        if (is_string($value)) {
            $maxBytes = (int) $this->config->get('activelayer.signals.max_bytes', 65536);

            if (trim($value) === '' || strlen($value) > $maxBytes) {
                return [];
            }

            $value = json_decode($value, true, self::MAX_DEPTH + 2);
        }

        if (! is_array($value)) {
            return [];
        }

        $nodes = 0;

        return $this->sanitize($value, 1, $nodes);
    }

    /**
     * Keep only scalars and nested arrays, within depth and size limits.
     *
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function sanitize(array $value, int $depth, int &$nodes): array
    {
        $clean = [];

        foreach ($value as $key => $item) {
            if (++$nodes > self::MAX_NODES) {
                break;
            }

            if (is_string($key)) {
                $key = mb_substr($key, 0, self::MAX_KEY_LENGTH);
            }

            if (is_array($item)) {
                if ($depth < self::MAX_DEPTH) {
                    $clean[$key] = $this->sanitize($item, $depth + 1, $nodes);
                }

                continue;
            }

            if (is_string($item)) {
                $clean[$key] = mb_substr($item, 0, self::MAX_STRING_LENGTH);
            } elseif (is_bool($item) || is_int($item) || is_float($item) || $item === null) {
                $clean[$key] = $item;
            }
        }

        return $clean;
    }

    /**
     * @return array<string, mixed>
     */
    private function honeypot(mixed $value): array
    {
        $text = '';
        $filled = false;

        if (is_scalar($value)) {
            $text = mb_substr(trim(strip_tags((string) $value)), 0, self::MAX_HONEYPOT_LENGTH);
            $filled = $text !== '';
        } elseif ($value !== null) {
            // A non-scalar value means the field was tampered with.
            $filled = true;
        }

        return [
            'honeypot_filled' => $filled,
            'honeypot_value' => $text,
            'honeypot_prefilled' => false,
            'honeypot_focused' => false,
            'honeypot_focus_time' => null,
            'honeypot_input_time' => null,
        ];
    }

    /**
     * Check that the payload is recent: at most an hour old, and at most
     * CLOCK_SKEW_MS ahead of the server clock. Times are in milliseconds.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function isFresh(string $collector, array $payload): bool
    {
        $now = (int) (microtime(true) * 1000);

        if ($collector === Collectors::ENVIRONMENT) {
            $checked = $this->integer($payload['check_timestamp'] ?? null);

            return $checked > 0
                && $checked <= $now + self::CLOCK_SKEW_MS
                && $checked > $now - self::MAX_AGE_MS;
        }

        $submitted = $this->integer($payload['form_submit'] ?? null);
        $began = $this->integer($payload['input_begin'] ?? null);

        return $submitted > 0
            && $submitted <= $now + self::CLOCK_SKEW_MS
            && $submitted >= $now - self::MAX_AGE_MS
            && ($began <= 0 || $began <= $submitted);
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || $value === [] || (is_string($value) && trim($value) === '');
    }
}
