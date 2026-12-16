<?php

use ActiveLayer\Laravel\Facades\ActiveLayer;
use ActiveLayer\Laravel\Tests\Fixtures\Livewire\ContactForm;
use ActiveLayer\Laravel\Tests\Fixtures\Livewire\PlainForm;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;

beforeEach(function () {
    $this->app->register(LivewireServiceProvider::class);
});

it('renders the signal fields bound to the component', function () {
    Livewire::test(ContactForm::class)
        ->assertSeeHtml('wire:model="activelayerSignals.environment"')
        ->assertSeeHtml('wire:model="activelayerSignals.honeypot"');
});

it('lets a clean submission through with the signals in the context', function () {
    $fake = ActiveLayer::fake();
    $signals = $this->signalFields();

    Livewire::test(ContactForm::class)
        ->set('email', 'jane@example.com')
        ->set('body', 'Hello')
        ->set('activelayerSignals.environment', $signals['activelayer_env_signals'])
        ->set('activelayerSignals.behavioral', $signals['activelayer_behavioral_signals'])
        ->set('activelayerSignals.honeypot', '')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('sent', true);

    $fake->assertChecked(fn (array $submission) => $submission['email'] === 'jane@example.com'
        && $submission['message'] === 'Hello'
        && is_string($submission['context']['form_id'])
        && $submission['context']['signal_integrity'] === ['environment' => 'ok', 'behavioral' => 'ok', 'honeypot' => 'present']
        && $submission['context']['environment_signals']['screen']['height'] === 900
        && ! array_key_exists('activelayerSignals', $submission));
});

it('adds a validation error for spam', function () {
    ActiveLayer::fake(true);

    Livewire::test(ContactForm::class)
        ->set('body', 'Buy now')
        ->call('submit')
        ->assertHasErrors('spam')
        ->assertSet('sent', false)
        ->assertSee('Your submission could not be accepted.');
});

it('reports untouched signal fields as empty', function () {
    $fake = ActiveLayer::fake();

    Livewire::test(ContactForm::class)->set('body', 'Hello')->call('submit');

    $fake->assertChecked(fn (array $submission) => $submission['context']['signal_integrity']
        === ['environment' => 'empty', 'behavioral' => 'empty', 'honeypot' => 'present']);
});

it('sends a filled honeypot', function () {
    $fake = ActiveLayer::fake();

    Livewire::test(ContactForm::class)->set('activelayerSignals.honeypot', 'bot@spam.test')->call('submit');

    $fake->assertChecked(fn (array $submission) => $submission['context']['honeypot_signals']['honeypot_filled'] === true);
});

it('lets the submission through when the check fails open', function () {
    ActiveLayer::fake()->failOpen();

    Livewire::test(ContactForm::class)->set('body', 'Hello')->call('submit')->assertSet('sent', true);
});

it('can check without rendered signals', function () {
    $fake = ActiveLayer::fake(true);

    Livewire::test(PlainForm::class)->call('submit')->assertSet('spam', true);

    $fake->assertChecked(fn (array $submission) => $submission['message'] === 'Hello'
        && ! array_key_exists('signal_integrity', $submission['context']));
});
