<?php

use ActiveLayer\Laravel\View\Components\Signals;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

it('renders the hidden fields and the honeypot', function () {
    $html = Blade::render('<x-activelayer-signals />');

    expect($html)
        ->toContain('name="activelayer_env_signals"')
        ->toContain('class="activelayer-env-signals"')
        ->toContain('name="activelayer_behavioral_signals"')
        ->toContain('class="activelayer-behavioral-signals"')
        ->toContain('name="al_hp_email"')
        ->toContain('class="activelayer-hp-field"')
        ->toContain('tabindex="-1"')
        ->toContain('aria-hidden="true"')
        ->not->toContain('wire:model')
        ->not->toContain('<script');
});

it('renders the script tag from the configured URL', function () {
    config(['activelayer.signals.script_url' => 'https://cdn.example.test/signals.js']);

    $html = Blade::render('<x-activelayer-signals /><x-activelayer-signals />');

    expect(substr_count($html, '<script src="https://cdn.example.test/signals.js" defer'))->toBe(1)
        ->and(substr_count($html, 'name="al_hp_email"'))->toBe(2);
});

it('renders the script tag for the published asset', function () {
    $directory = public_path(Signals::PUBLIC_DIRECTORY);
    $file = $directory.'/'.Signals::SCRIPT_FILE;

    @mkdir($directory, 0777, true);
    file_put_contents($file, '// built asset placeholder');

    try {
        expect(Blade::render('<x-activelayer-signals />'))
            ->toContain('/vendor/activelayer/signals.js?v=');
    } finally {
        @unlink($file);
        @rmdir($directory);
    }
});

it('can leave the script out and render it from a directive', function () {
    config(['activelayer.signals.script_url' => 'https://cdn.example.test/signals.js']);

    expect(Blade::render('<x-activelayer-signals :script="false" />'))->not->toContain('<script')
        ->and(Blade::render('@activelayerSignalsScript'))->toContain('<script src="https://cdn.example.test/signals.js" defer');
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
