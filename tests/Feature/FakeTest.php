<?php

use ActiveLayer\Laravel\Events\SpamDetected;
use ActiveLayer\Laravel\Facades\ActiveLayer;
use ActiveLayer\Laravel\Verdict;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

it('returns clean verdicts by default', function () {
    $fake = ActiveLayer::fake();

    $verdict = ActiveLayer::check(['message' => 'Hello']);

    expect($verdict->isSpam())->toBeFalse()->and($verdict->detectionId())->toBe('fake-1');

    $fake->assertChecked(fn (array $submission) => $submission['message'] === 'Hello')
        ->assertCheckedTimes(1);
});

it('returns spam verdicts when asked', function () {
    Event::fake([SpamDetected::class]);

    ActiveLayer::fake(true);

    expect(ActiveLayer::check(['message' => 'Hello'])->isSpam())->toBeTrue();

    Event::assertDispatched(SpamDetected::class);
});

it('returns a sequence of verdicts and then the default', function () {
    ActiveLayer::fake()->sequence(true, Verdict::clean('det_x'));

    expect(ActiveLayer::check(['message' => 'a'])->isSpam())->toBeTrue()
        ->and(ActiveLayer::check(['message' => 'b'])->detectionId())->toBe('det_x')
        ->and(ActiveLayer::check(['message' => 'c'])->isSpam())->toBeFalse();
});

it('decides the verdict with a closure', function () {
    ActiveLayer::fake(fn (array $submission) => str_contains($submission['message'], 'casino'));

    expect(ActiveLayer::check(['message' => 'Best casino'])->isSpam())->toBeTrue()
        ->and(ActiveLayer::check(['message' => 'Hi'])->isSpam())->toBeFalse();
});

it('can pretend the check failed open', function () {
    ActiveLayer::fake()->failOpen();

    expect(ActiveLayer::check(['message' => 'Hello'])->failedOpen())->toBeTrue();
});

it('records feedback', function () {
    $fake = ActiveLayer::fake();

    $fake->assertNoFeedbackSent()->assertNothingChecked();

    ActiveLayer::feedback('det_1', true);

    $fake->assertFeedbackSent('det_1', true);
});
