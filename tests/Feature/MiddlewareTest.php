<?php

use ActiveLayer\Laravel\Contracts\SpamResponder;
use ActiveLayer\Laravel\Facades\ActiveLayer;
use ActiveLayer\Laravel\Http\Middleware\ProtectAgainstSpam;
use ActiveLayer\Laravel\Responders\SilentAcceptResponder;
use ActiveLayer\Laravel\Responders\UnprocessableResponder;
use ActiveLayer\Laravel\Verdict;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->handled = false;

    Route::middleware(['web', 'activelayer.protect:form,email=email,message=body'])
        ->post('/contact', function (Request $request) {
            $this->handled = true;

            return response()->json([
                'detection_id' => $request->attributes->get(ProtectAgainstSpam::VERDICT_ATTRIBUTE)?->detectionId(),
            ]);
        })->name('contact.store');

    // The CSRF middleware class name differs between Laravel versions.
    $this->withoutMiddleware([
        'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery',
        'Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken',
        'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
    ]);
});

it('lets a clean submission through and exposes the verdict', function () {
    $fake = ActiveLayer::fake();

    $this->post('/contact', ['email' => 'jane@example.com', 'body' => 'Hello'] + $this->signalFields())
        ->assertOk()
        ->assertJson(['detection_id' => 'fake-1']);

    $fake->assertChecked(fn (array $submission) => $submission['data_type'] === 'form'
        && $submission['email'] === 'jane@example.com'
        && $submission['message'] === 'Hello'
        && ! array_key_exists('name', $submission)
        && $submission['context']['form_id'] === 'contact.store'
        && $submission['context']['signal_integrity']['behavioral'] === 'ok');
});

it('redirects back with errors by default', function () {
    ActiveLayer::fake(true);

    $this->from('/contact-form')
        ->post('/contact', ['email' => 'jane@example.com', 'body' => 'Buy now'])
        ->assertRedirect('/contact-form')
        ->assertSessionHasErrors('spam')
        ->assertSessionHasInput('body', 'Buy now')
        ->assertSessionHasInput('email', 'jane@example.com');

    expect($this->handled)->toBeFalse();
});

it('never flashes passwords, signal fields or inputs the app excludes', function () {
    ActiveLayer::fake(true);

    app(ExceptionHandler::class)->dontFlash(['card_number']);

    $this->from('/contact-form')
        ->post('/contact', [
            'body' => 'Buy now',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
            'current_password' => 'old-secret',
            'card_number' => '4111111111111111',
        ] + $this->signalFields())
        ->assertRedirect('/contact-form')
        ->assertSessionHasErrors('spam')
        ->assertSessionHasInput('body', 'Buy now');

    $flashed = session()->getOldInput();

    expect(array_keys($flashed))->toBe(['body'])
        ->and(json_encode(session()->all()))
        ->not->toContain('old-secret')
        ->not->toContain('new-secret')
        ->not->toContain('4111111111111111')
        ->not->toContain('check_timestamp');
});

it('answers JSON requests with a 422 by default', function () {
    ActiveLayer::fake(true);

    $this->postJson('/contact', ['body' => 'Buy now'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('spam');

    expect($this->handled)->toBeFalse();
});

it('can always answer with a 422', function () {
    config(['activelayer.responder' => UnprocessableResponder::class]);
    ActiveLayer::fake(true);

    $this->post('/contact', ['body' => 'Buy now'])->assertStatus(422);
    $this->postJson('/contact', ['body' => 'Buy now'])->assertStatus(422)->assertJsonValidationErrors('spam');

    expect($this->handled)->toBeFalse();
});

it('can silently accept spam', function () {
    config(['activelayer.responder' => SilentAcceptResponder::class]);
    ActiveLayer::fake(true);

    $this->from('/contact-form')->post('/contact', ['body' => 'Buy now'])
        ->assertRedirect('/contact-form')
        ->assertSessionHasNoErrors();

    $this->postJson('/contact', ['body' => 'Buy now'])->assertNoContent();

    expect($this->handled)->toBeFalse();
});

it('accepts a custom responder', function () {
    $this->app->bind(SpamResponder::class, fn () => new class implements SpamResponder
    {
        public function respond(Request $request, Closure $next, Verdict $verdict): mixed
        {
            return response('blocked '.$verdict->detectionId(), 418);
        }
    });

    ActiveLayer::fake(true);

    $this->post('/contact', ['body' => 'Buy now'])->assertStatus(418)->assertSee('blocked fake-1');
});

it('lets the submission through when the check fails open', function () {
    ActiveLayer::fake()->failOpen();

    $this->post('/contact', ['body' => 'Hello'])->assertOk();

    expect($this->handled)->toBeTrue();
});

it('does not check safe requests', function () {
    $fake = ActiveLayer::fake(true);

    Route::middleware('activelayer.protect')->get('/page', fn () => 'ok');

    $this->get('/page')->assertOk();

    $fake->assertNothingChecked();
});

it('builds the middleware string', function () {
    expect(ProtectAgainstSpam::using('review', ['email' => 'email', 'message' => ['title', 'body']]))
        ->toBe(ProtectAgainstSpam::class.':review,email=email,message=title+body');

    $fake = ActiveLayer::fake();

    Route::middleware(ProtectAgainstSpam::using('review', ['message' => ['title', 'body']]))
        ->post('/reviews', fn () => 'ok');

    $this->post('/reviews', ['title' => 'Great', 'body' => 'Loved it'])->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['data_type'] === 'review'
        && $submission['message'] === "Great\nLoved it");
});
