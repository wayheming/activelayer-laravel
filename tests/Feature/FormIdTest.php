<?php

use ActiveLayer\Laravel\Facades\ActiveLayer;
use Illuminate\Support\Facades\Route;

it('uses the route name as the form id', function () {
    $fake = ActiveLayer::fake();

    Route::middleware('activelayer.protect')->post('/invites/{token}', fn () => 'ok')->name('invites.accept');

    $this->post('/invites/s3cr3t-invite-token', ['message' => 'Hello'])->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['context']['form_id'] === 'invites.accept'
        && ! str_contains(json_encode($submission), 's3cr3t-invite-token'));
});

it('uses the route URI template, never the resolved path, for unnamed routes', function () {
    $fake = ActiveLayer::fake();

    Route::middleware('activelayer.protect')->post('/onboarding/{token}/profile', fn () => 'ok');

    $this->post('/onboarding/s3cr3t-onboarding-token/profile', ['message' => 'Hello'])->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['context']['form_id'] === 'onboarding/{token}/profile'
        && ! str_contains(json_encode($submission), 's3cr3t-onboarding-token'));
});

it('omits the form id when there is no route', function () {
    $fake = ActiveLayer::fake();

    ActiveLayer::check(['message' => 'Hello']);

    $fake->assertChecked(fn (array $submission) => ! isset($submission['context']['form_id']));
});

it('keeps a form id passed explicitly', function () {
    $fake = ActiveLayer::fake();

    ActiveLayer::check(['message' => 'Hello', 'context' => ['form_id' => 'newsletter']]);

    $fake->assertChecked(fn (array $submission) => $submission['context']['form_id'] === 'newsletter');
});
