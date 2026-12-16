<?php

namespace ActiveLayer\Laravel\Signals;

/**
 * The hidden form fields rendered by <x-activelayer-signals />.
 */
final class SignalFields
{
    public const ENVIRONMENT = 'activelayer_env_signals';

    public const BEHAVIORAL = 'activelayer_behavioral_signals';

    public const HONEYPOT = 'al_hp_email';

    public const ENVIRONMENT_CLASS = 'activelayer-env-signals';

    public const BEHAVIORAL_CLASS = 'activelayer-behavioral-signals';

    public const HONEYPOT_CLASS = 'activelayer-hp-field';

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return [self::ENVIRONMENT, self::BEHAVIORAL, self::HONEYPOT];
    }
}
