<?php

use ActiveLayer\Laravel\View\Components\Signals;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

it('renders the three fields with the markup the script expects', function () {
    $html = Blade::render('<x-activelayer-signals />');

    expect($html)
        ->toContain('<div class="activelayer-env-wrap activelayer-offscreen" aria-hidden="true"')
        ->toContain('<input type="text" name="activelayer_env_signals" value="" class="activelayer-env-signals" autocomplete="off" tabindex="-1" />')
        ->toContain('<div class="activelayer-behavioral-wrap activelayer-offscreen" aria-hidden="true"')
        ->toContain('<input type="text" name="activelayer_behavioral_signals" value="" class="activelayer-behavioral-signals" autocomplete="off" tabindex="-1" />')
        ->toContain('<div class="activelayer-hp-wrap activelayer-offscreen" aria-hidden="true"')
        ->toContain('<label class="activelayer-sr-only">Leave this field empty</label>')
        ->toContain('<input type="email" name="al_hp_email" value="" class="activelayer-hp-field" autocomplete="off" tabindex="-1" />')
        ->toContain('left:-9999px!important')
        ->not->toContain('wire:model');
});

it('renders the script tag once per page', function () {
    config(['activelayer.signals.script_url' => 'https://cdn.example.test/signals.js']);

    $html = Blade::render('<x-activelayer-signals /><x-activelayer-signals />');

    expect(substr_count($html, '<script src="https://cdn.example.test/signals.js" defer'))->toBe(1)
        ->and(substr_count($html, 'name="al_hp_email"'))->toBe(2);
});

it('renders only the honeypot while the script is not installed', function () {
    config(['activelayer.signals.script_url' => null]);

    $html = Blade::render('<x-activelayer-signals />');

    expect($html)
        ->toContain('name="al_hp_email"')
        ->not->toContain('activelayer_env_signals')
        ->not->toContain('activelayer_behavioral_signals')
        ->not->toContain('<script');
});

it('renders all fields and the script tag for the published asset', function () {
    config(['activelayer.signals.script_url' => null]);

    $directory = public_path(Signals::PUBLIC_DIRECTORY);
    $file = $directory.'/'.Signals::SCRIPT_FILE;

    @mkdir($directory, 0777, true);
    file_put_contents($file, '// built asset placeholder');

    try {
        expect(Blade::render('<x-activelayer-signals />'))
            ->toContain('/vendor/activelayer/signals.js?v=')
            ->toContain('name="activelayer_env_signals"')
            ->toContain('name="activelayer_behavioral_signals"');
    } finally {
        @unlink($file);
        @rmdir($directory);
    }
});

it('can leave the script out and render it from a directive', function () {
    expect(Blade::render('<x-activelayer-signals :script="false" />'))
        ->toContain('name="activelayer_env_signals"')
        ->not->toContain('<script')
        ->and(Blade::render('@activelayerSignalsScript'))
        ->toContain('<script src="https://example.test/vendor/activelayer/signals.js" defer');
});

it('does not render a collector that is switched off', function () {
    config(['activelayer.signals.collectors.environment' => false]);

    expect(Blade::render('<x-activelayer-signals />'))
        ->not->toContain('activelayer_env_signals')
        ->toContain('name="activelayer_behavioral_signals"');
});

it('hides the fields with inline styles by default', function () {
    expect(substr_count(Blade::render('<x-activelayer-signals />'), 'style="position:absolute!important;'))->toBe(3);
});

it('renders no inline styles when they are turned off for a strict CSP', function () {
    config(['activelayer.signals.inline_styles' => false]);

    expect(Blade::render('<x-activelayer-signals />'))
        ->not->toContain('style=')
        ->toContain('<div class="activelayer-env-wrap activelayer-offscreen" aria-hidden="true">')
        ->toContain('<div class="activelayer-behavioral-wrap activelayer-offscreen" aria-hidden="true">')
        ->toContain('<div class="activelayer-hp-wrap activelayer-offscreen" aria-hidden="true">');
});

it('ships the stylesheet of @activelayer/signals, which hides every wrapper the component renders', function () {
    $css = (string) file_get_contents(__DIR__.'/../../resources/dist/signals.css');
    $html = Blade::render('<x-activelayer-signals />');

    expect($css)
        ->toContain('.activelayer-offscreen')
        ->toContain('.activelayer-env-wrap')
        ->toContain('.activelayer-behavioral-wrap')
        ->toContain('.activelayer-hp-wrap')
        ->and(preg_match('/left:\s*-9999px\s*!important/', $css))->toBe(1)
        ->and(substr_count($html, 'activelayer-offscreen'))->toBe(3);
});

it('vendors the script and the stylesheet from the same release', function () {
    $script = (string) file_get_contents(__DIR__.'/../../resources/dist/signals.js');
    $notes = (string) file_get_contents(__DIR__.'/../../resources/dist/README.md');

    preg_match('/@activelayer\/signals v(\d+\.\d+\.\d+)/', $script, $version);

    expect($version[1] ?? null)->not->toBeNull()
        ->and($notes)->toContain('v'.$version[1]);
});

it('renders the stylesheet link from a directive', function () {
    expect(Blade::render('@activelayerSignalsStyles'))->toBe('');

    config(['activelayer.signals.stylesheet_url' => 'https://cdn.example.test/signals.css']);

    expect(Blade::render('@activelayerSignalsStyles'))
        ->toBe('<link rel="stylesheet" href="https://cdn.example.test/signals.css" data-activelayer-styles>');
});

it('links the published stylesheet', function () {
    $directory = public_path(Signals::PUBLIC_DIRECTORY);
    $file = $directory.'/'.Signals::STYLESHEET_FILE;

    @mkdir($directory, 0777, true);
    copy(__DIR__.'/../../resources/dist/signals.css', $file);

    try {
        expect(Blade::render('@activelayerSignalsStyles'))->toContain('/vendor/activelayer/signals.css?v=');
    } finally {
        @unlink($file);
        @rmdir($directory);
    }
});

it('binds the fields to a Livewire property', function () {
    $html = Blade::render('<x-activelayer-signals livewire-model="activelayerSignals" />');

    expect($html)
        ->toContain('wire:model="activelayerSignals.environment"')
        ->toContain('wire:model="activelayerSignals.behavioral"')
        ->toContain('wire:model="activelayerSignals.honeypot"');
});

it('renders nothing when signals are disabled', function () {
    config(['activelayer.signals.enabled' => false]);

    expect(trim(Blade::render('<x-activelayer-signals />')))->toBe('');
});

it('registers the publishable groups', function () {
    $groups = array_keys(ServiceProvider::$publishGroups);

    expect($groups)->toContain('activelayer-config', 'activelayer-views', 'activelayer-lang', 'activelayer-assets');
});
