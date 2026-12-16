<?php

namespace ActiveLayer\Laravel\Tests;

use ActiveLayer\Laravel\ActiveLayerServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ActiveLayerServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('app.url', 'https://example.test');
        $app['config']->set('activelayer.key', 'test-key');
        $app['config']->set('activelayer.base_url', 'https://api.activelayer.test/api/v1');
    }

    /**
     * The fixture payload the client-signals script posts with a form.
     *
     * @return array<string, string>
     */
    protected function signalFields(): array
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/Fixtures/signals.json'), true);

        return [
            'activelayer_env_signals' => json_encode($fixture['activelayer_env_signals']),
            'activelayer_behavioral_signals' => json_encode($fixture['activelayer_behavioral_signals']),
            'al_hp_email' => $fixture['al_hp_email'],
        ];
    }
}
