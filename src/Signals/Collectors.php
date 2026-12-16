<?php

namespace ActiveLayer\Laravel\Signals;

use ActiveLayer\Laravel\View\Components\Signals;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Decides which signal collectors are in use.
 *
 * A collector that is switched off, or that cannot run because the
 * client-signals script is not installed, is not rendered, not read and not
 * reported: its absence says nothing about the visitor.
 */
class Collectors
{
    public const ENVIRONMENT = 'environment';

    public const BEHAVIORAL = 'behavioral';

    public const HONEYPOT = 'honeypot';

    public function __construct(private readonly Config $config) {}

    public function enabled(string $collector): bool
    {
        if (! $this->config->get('activelayer.signals.enabled', true)
            || ! $this->config->get('activelayer.signals.collectors.'.$collector, true)) {
            return false;
        }

        // The honeypot is plain HTML. The other two need the script.
        return $collector === self::HONEYPOT || Signals::scriptUrl() !== null;
    }

    /**
     * The enabled collectors and their form field names.
     *
     * @return array<string, string>
     */
    public function fields(): array
    {
        return array_filter([
            self::ENVIRONMENT => SignalFields::ENVIRONMENT,
            self::BEHAVIORAL => SignalFields::BEHAVIORAL,
            self::HONEYPOT => SignalFields::HONEYPOT,
        ], fn (string $collector): bool => $this->enabled($collector), ARRAY_FILTER_USE_KEY);
    }
}
