<?php

use ActiveLayer\Laravel\Facades\ActiveLayer;
use ActiveLayer\Laravel\Rules\NotSpam;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

class ContactRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'body' => ['required', 'string', new NotSpam(fields: ['email' => 'email', 'name' => 'name', 'message' => 'body'], type: 'form')],
        ];
    }
}

beforeEach(function () {
    Route::post('/contact', fn (ContactRequest $request) => response()->json(['ok' => true]))->name('contact.store');
});

it('passes a clean submission and sends the mapped fields', function () {
    $fake = ActiveLayer::fake();

    $this->postJson('/contact', ['email' => 'jane@example.com', 'name' => 'Jane', 'body' => 'Hello'] + $this->signalFields())
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['data_type'] === 'form'
        && $submission['email'] === 'jane@example.com'
        && $submission['name'] === 'Jane'
        && $submission['message'] === 'Hello'
        && $submission['context']['form_id'] === 'contact.store'
        && $submission['context']['signal_integrity']['environment'] === 'ok'
        && $submission['context']['environment_signals']['timezone'] === 'Europe/Berlin'
        && $submission['context']['behavioral_signals']['mouse']['click_count'] === 6
        && $submission['context']['honeypot_signals']['honeypot_filled'] === false);
});

it('fails validation for spam', function () {
    ActiveLayer::fake(true);

    $this->postJson('/contact', ['email' => 'jane@example.com', 'body' => 'Buy now'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body' => 'Your submission could not be accepted.']);
});

it('lets the submission through when the check fails open', function () {
    ActiveLayer::fake()->failOpen();

    $this->postJson('/contact', ['email' => 'jane@example.com', 'body' => 'Hello'])->assertOk();
});

it('does not call the API when validation already failed', function () {
    $fake = ActiveLayer::fake(true);

    $this->postJson('/contact', ['email' => 'not-an-email', 'body' => 'Hello'])
        ->assertUnprocessable()
        ->assertJsonMissingValidationErrors('body');

    $fake->assertNothingChecked();
});

it('runs even when its attribute is empty', function () {
    $fake = ActiveLayer::fake(true);

    $validator = Validator::make(
        ['email' => 'jane@example.com', 'message' => ''],
        ['message' => [new NotSpam]],
    );

    expect($validator->fails())->toBeTrue();

    $fake->assertCheckedTimes(1);
});

it('uses the config field map and type by default', function () {
    config(['activelayer.fields' => ['email' => 'contact.email', 'message' => ['subject', 'text']], 'activelayer.type' => 'review']);

    $fake = ActiveLayer::fake();

    $rule = new NotSpam;

    $passes = Validator::make(
        ['contact' => ['email' => 'jane@example.com'], 'subject' => 'Great', 'text' => 'Loved it'],
        ['text' => [$rule]],
    )->passes();

    expect($passes)->toBeTrue()->and($rule->verdict()?->isClean())->toBeTrue();

    $fake->assertChecked(fn (array $submission) => $submission['data_type'] === 'review'
        && $submission['email'] === 'jane@example.com'
        && $submission['message'] === "Great\nLoved it");
});

it('supports a custom message and extra context', function () {
    $fake = ActiveLayer::fake(true);

    $validator = Validator::make(
        ['message' => 'Hello'],
        ['message' => [new NotSpam(context: ['form_id' => 'newsletter', 'form_name' => 'Newsletter'], message: 'Nope.')]],
    );

    expect($validator->errors()->first('message'))->toBe('Nope.');

    $fake->assertChecked(fn (array $submission) => $submission['context']['form_id'] === 'newsletter'
        && $submission['context']['form_name'] === 'Newsletter');
});
