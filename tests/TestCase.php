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

        // The client-signals script counts as installed, so all collectors run.
        $app['config']->set('activelayer.signals.script_url', 'https://example.test/vendor/activelayer/signals.js');
    }

    /**
     * The fixture payload the client-signals script posts with a form.
     *
     * @param  array<string, mixed>  $environment  Overrides for the environment payload.
     * @param  array<string, mixed>  $behavioral  Overrides for the behavioral payload.
     * @return array<string, string>
     */
    public function signalFields(array $environment = [], array $behavioral = []): array
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/Fixtures/signals.json'), true);
        $now = (int) (microtime(true) * 1000);

        $environment += $fixture['activelayer_env_signals'];
        $behavioral += $fixture['activelayer_behavioral_signals'];

        foreach (['check_timestamp'] as $key) {
            $environment[$key] += $now;
        }

        foreach (['input_begin', 'form_submit'] as $key) {
            $behavioral[$key] += $now;
        }

        return [
            'activelayer_env_signals' => json_encode($environment),
            'activelayer_behavioral_signals' => json_encode($behavioral),
            'al_hp_email' => $fixture['al_hp_email'],
        ];
    }
}
