<?php

namespace ActiveLayer\Laravel\View\Components;

use ActiveLayer\Laravel\Signals\Collectors;
use ActiveLayer\Laravel\Signals\SignalFields;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Renders the client-signal hidden fields, the honeypot and the script tag.
 *
 * <x-activelayer-signals />
 * <x-activelayer-signals livewire-model="activelayerSignals" />
 */
class Signals extends Component
{
    public const PUBLIC_DIRECTORY = 'vendor/activelayer';

    public const SCRIPT_FILE = 'signals.js';

    public const STYLESHEET_FILE = 'signals.css';

    /**
     * @param  string|null  $livewireModel  The Livewire property the fields are bound to.
     * @param  bool  $script  Whether to render the script tag with the fields.
     */
    public function __construct(
        public ?string $livewireModel = null,
        public bool $script = true,
    ) {}

    public function render(): View
    {
        $collectors = app(Collectors::class);

        return view('activelayer::components.signals', [
            'signalsScriptUrl' => $this->script ? static::scriptUrl() : null,
            'inlineStyles' => (bool) config('activelayer.signals.inline_styles', true),
            'collectors' => [
                'environment' => $collectors->enabled(Collectors::ENVIRONMENT),
                'behavioral' => $collectors->enabled(Collectors::BEHAVIORAL),
                'honeypot' => $collectors->enabled(Collectors::HONEYPOT),
            ],
            'fields' => [
                'environment' => ['name' => SignalFields::ENVIRONMENT, 'class' => SignalFields::ENVIRONMENT_CLASS],
                'behavioral' => ['name' => SignalFields::BEHAVIORAL, 'class' => SignalFields::BEHAVIORAL_CLASS],
                'honeypot' => ['name' => SignalFields::HONEYPOT, 'class' => SignalFields::HONEYPOT_CLASS],
            ],
        ]);
    }

    /**
     * The URL of the client-signals script, or null when it is not available.
     *
     * This is the hook for the @activelayer/signals build: publish it with
     * "vendor:publish --tag=activelayer-assets" or set
     * activelayer.signals.script_url.
     */
    public static function scriptUrl(): ?string
    {
        $configured = config('activelayer.signals.script_url');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $path = public_path(self::PUBLIC_DIRECTORY.'/'.self::SCRIPT_FILE);

        if (! is_file($path)) {
            return null;
        }

        return asset(self::PUBLIC_DIRECTORY.'/'.self::SCRIPT_FILE).'?v='.filemtime($path);
    }

    /**
     * The URL of the stylesheet that keeps the fields off screen, or null
     * when it is not available. Only needed when inline styles are off.
     */
    public static function stylesheetUrl(): ?string
    {
        $configured = config('activelayer.signals.stylesheet_url');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $path = public_path(self::PUBLIC_DIRECTORY.'/'.self::STYLESHEET_FILE);

        if (! is_file($path)) {
            return null;
        }

        return asset(self::PUBLIC_DIRECTORY.'/'.self::STYLESHEET_FILE).'?v='.filemtime($path);
    }

    /**
     * The stylesheet link, for the <head> of a layout: @activelayerSignalsStyles
     */
    public static function stylesheetTag(): string
    {
        $url = static::stylesheetUrl();

        return $url === null ? '' : '<link rel="stylesheet" href="'.e($url).'" data-activelayer-styles>';
    }

    /**
     * The script tag on its own, for layouts: @activelayerSignalsScript
     */
    public static function scriptTag(): string
    {
        $url = static::scriptUrl();

        return $url === null ? '' : '<script src="'.e($url).'" defer data-activelayer-script></script>';
    }
}
