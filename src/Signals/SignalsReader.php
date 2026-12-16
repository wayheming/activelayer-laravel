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

    public function __construct(private readonly Config $config) {}

    /**
     * Build the signal entries of the request context from submitted input.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, mixed>
     */
    public function context(array $input): array
    {
        if (! $this->config->get('activelayer.signals.enabled', true)) {
            return [];
        }

        $rendered = false;

        foreach (SignalFields::names() as $name) {
            if (array_key_exists($name, $input)) {
                $rendered = true;

                break;
            }
        }

        // A form without the Blade component posts none of the fields. That is
        // not evidence of tampering unless the app says every form has them.
        if (! $rendered && ! $this->config->get('activelayer.signals.required', false)) {
            return [];
        }

        $context = [];

        $environment = $this->decode($input[SignalFields::ENVIRONMENT] ?? null);
        $behavioral = $this->decode($input[SignalFields::BEHAVIORAL] ?? null);

        if ($environment !== []) {
            $context['environment_signals'] = $environment;
        }

        if ($behavioral !== []) {
            $context['behavioral_signals'] = $behavioral;
        }

        if (array_key_exists(SignalFields::HONEYPOT, $input)) {
            $context['honeypot_signals'] = $this->honeypot($input[SignalFields::HONEYPOT]);
        }

        $context['signal_integrity'] = [
            'environment' => $this->state($input, SignalFields::ENVIRONMENT),
            'behavioral' => $this->state($input, SignalFields::BEHAVIORAL),
            'honeypot' => array_key_exists(SignalFields::HONEYPOT, $input) ? 'present' : 'absent',
        ];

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
     * @param  array<array-key, mixed>  $input
     */
    private function state(array $input, string $name): string
    {
        if (! array_key_exists($name, $input)) {
            return 'absent';
        }

        $value = $input[$name];

        if (is_array($value)) {
            return $value === [] ? 'empty' : 'ok';
        }

        return is_string($value) && trim($value) !== '' ? 'ok' : 'empty';
    }
}
