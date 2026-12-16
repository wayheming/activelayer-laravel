<?php

use ActiveLayer\Laravel\Events\SpamDetected;
use ActiveLayer\Laravel\Events\SubmissionChecked;
use ActiveLayer\Laravel\Exceptions\ActiveLayerException;
use ActiveLayer\Laravel\Facades\ActiveLayer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Http::preventStrayRequests();
});

it('sends a check and returns the verdict', function () {
    Http::fake([
        'api.activelayer.test/api/v1/check' => Http::response([
            'is_spam' => true,
            'detection_id' => 'det_123',
            'execution_time' => 0.042,
        ]),
    ]);

    $verdict = ActiveLayer::check([
        'email' => 'jane@example.com',
        'name' => 'Jane',
        'message' => 'Hello there',
        'ip' => '203.0.113.7',
        'user_agent' => 'TestAgent/1.0',
        'context' => ['form_id' => 'contact'],
    ]);

    expect($verdict->isSpam())->toBeTrue()
        ->and($verdict->detectionId())->toBe('det_123')
        ->and($verdict->executionTime())->toBe(0.042)
        ->and($verdict->wasChecked())->toBeTrue();

    Http::assertSent(function (Request $request) {
        return $request->method() === 'POST'
            && $request->url() === 'https://api.activelayer.test/api/v1/check'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['data_type'] === 'form'
            && $request['email'] === 'jane@example.com'
            && $request['name'] === 'Jane'
            && $request['message'] === 'Hello there'
            && $request['ip'] === '203.0.113.7'
            && $request['user_agent'] === 'TestAgent/1.0'
            && $request['website_url'] === 'https://example.test'
            && is_int($request['timestamp'])
            && $request['context'] === ['form_id' => 'contact'];
    });
});

it('sends comments to the comment endpoint', function () {
    Http::fake(['*/check-comment' => Http::response(['is_spam' => false, 'detection_id' => 'det_c'])]);

    $verdict = ActiveLayer::check(['data_type' => 'comment', 'message' => 'Nice post']);

    expect($verdict->isClean())->toBeTrue();

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/check-comment'));
});

it('rejects an unknown submission type', function () {
    Http::fake();

    ActiveLayer::check(['data_type' => 'newsletter']);
})->throws(ActiveLayerException::class);

it('enforces the API field limits before sending', function () {
    Http::fake(['*' => Http::response(['is_spam' => false])]);

    ActiveLayer::check([
        'message' => str_repeat('a', 25000),
        'email' => str_repeat('b', 300),
        'ip' => 'not-an-ip',
        'website_url' => 'not a url',
        'context' => array_fill_keys(array_map(fn ($i) => "key_{$i}", range(1, 60)), 'x'),
    ]);

    Http::assertSent(function (Request $request) {
        $data = $request->data();

        return mb_strlen($data['message']) === 20000
            && mb_strlen($data['email']) === 255
            && ! array_key_exists('ip', $data)
            && ! array_key_exists('website_url', $data)
            && count($data['context']) === 50;
    });
});

it('fails open and logs when the API times out', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));
    Log::spy();

    $verdict = ActiveLayer::check(['message' => 'Hello']);

    expect($verdict->isSpam())->toBeFalse()
        ->and($verdict->failedOpen())->toBeTrue()
        ->and($verdict->detectionId())->toBeNull();

    Log::shouldHaveReceived('channel')->once();
});

it('fails open on a real connection failure', function () {
    Http::allowStrayRequests();
    config(['activelayer.base_url' => 'http://127.0.0.1:9/api/v1', 'activelayer.timeout' => 1, 'activelayer.connect_timeout' => 1]);

    $verdict = ActiveLayer::check(['message' => 'Hello']);

    expect($verdict->failedOpen())->toBeTrue()->and($verdict->isSpam())->toBeFalse();
});

it('fails open on API errors', function (int $status) {
    Http::fake(['*' => Http::response(['error' => 'nope'], $status)]);

    $verdict = ActiveLayer::check(['message' => 'Hello']);

    expect($verdict->isSpam())->toBeFalse()
        ->and($verdict->failedOpen())->toBeTrue()
        ->and($verdict->reason())->toBe("HTTP {$status}");
})->with([401, 422, 429, 500, 503]);

it('fails open on an unexpected response body', function () {
    Http::fake(['*' => Http::response('<html>gateway</html>')]);

    expect(ActiveLayer::check(['message' => 'Hello'])->failedOpen())->toBeTrue();
});

it('does not treat a response without a boolean is_spam as a verdict', function (mixed $isSpam) {
    Http::fake(['*' => Http::response(['is_spam' => $isSpam, 'detection_id' => 'det_1'])]);

    $verdict = ActiveLayer::check(['message' => 'Hello']);

    expect($verdict->wasChecked())->toBeFalse()
        ->and($verdict->failedOpen())->toBeTrue()
        ->and($verdict->reason())->toBe('unexpected response body');
})->with([
    'null' => [null],
    'string true' => ['true'],
    'string false' => ['false'],
    'integer' => [1],
    'zero' => [0],
    'array' => [[true]],
]);

it('throws on a response without a boolean is_spam when fail_open is off', function () {
    config(['activelayer.fail_open' => false]);
    Http::fake(['*' => Http::response(['is_spam' => null, 'detection_id' => 'det_1'])]);

    ActiveLayer::check(['message' => 'Hello']);
})->throws(ActiveLayerException::class);

it('sends only the fields of the API contract', function () {
    Event::fake([SubmissionChecked::class]);
    Http::fake(['*' => Http::response(['is_spam' => false, 'detection_id' => 'det_1'])]);

    ActiveLayer::check([
        'message' => 'Hello',
        'email' => 'jane@example.com',
        'password' => 'hunter2-secret',
        'api_token' => 'tok_secret',
        'user' => ['id' => 7],
        'context' => ['form_id' => 'contact'],
    ]);

    $allowed = ['data_type', 'message', 'email', 'name', 'ip', 'user_agent', 'website_url', 'timestamp', 'context'];

    Http::assertSent(fn (Request $request) => array_diff(array_keys($request->data()), $allowed) === []
        && ! str_contains($request->body(), 'hunter2-secret')
        && ! str_contains($request->body(), 'tok_secret'));

    Event::assertDispatched(SubmissionChecked::class, fn (SubmissionChecked $event) => array_diff(array_keys($event->submission), $allowed) === []
        && $event->submission['email'] === 'jane@example.com');
});

it('throws instead of failing open when fail_open is off', function () {
    config(['activelayer.fail_open' => false]);
    Http::fake(['*' => Http::response([], 500)]);

    ActiveLayer::check(['message' => 'Hello']);
})->throws(ActiveLayerException::class);

it('does not retry by default', function () {
    Http::fake(['*' => Http::response([], 500)]);

    ActiveLayer::check(['message' => 'Hello']);

    Http::assertSentCount(1);
});

it('retries when configured', function () {
    config(['activelayer.retries' => 2, 'activelayer.retry_delay' => 0]);

    Http::fake(['*' => Http::sequence()
        ->pushStatus(500)
        ->pushStatus(500)
        ->push(['is_spam' => true, 'detection_id' => 'det_r']),
    ]);

    expect(ActiveLayer::check(['message' => 'Hello'])->isSpam())->toBeTrue();

    Http::assertSentCount(3);
});

it('skips the check without an API key', function () {
    config(['activelayer.key' => null]);
    Http::fake();

    $verdict = ActiveLayer::check(['message' => 'Hello']);

    expect($verdict->wasSkipped())->toBeTrue()->and($verdict->isSpam())->toBeFalse();

    Http::assertNothingSent();
});

it('skips the check when disabled', function () {
    config(['activelayer.enabled' => false]);
    Http::fake();

    expect(ActiveLayer::check(['message' => 'Hello'])->reason())->toBe('disabled');

    Http::assertNothingSent();
});

it('dispatches events', function () {
    Event::fake([SubmissionChecked::class, SpamDetected::class]);

    Http::fake(['*' => Http::sequence()
        ->push(['is_spam' => false, 'detection_id' => 'det_1'])
        ->push(['is_spam' => true, 'detection_id' => 'det_2']),
    ]);

    ActiveLayer::check(['message' => 'Hello']);

    Event::assertDispatched(SubmissionChecked::class, 1);
    Event::assertNotDispatched(SpamDetected::class);

    ActiveLayer::check(['message' => 'Buy now']);

    Event::assertDispatched(SubmissionChecked::class, 2);
    Event::assertDispatched(
        SpamDetected::class,
        fn (SpamDetected $event) => $event->verdict->detectionId() === 'det_2' && $event->submission['message'] === 'Buy now',
    );
});

it('sends feedback', function () {
    Http::fake(['*/feedback' => Http::response(['success' => true])]);

    expect(ActiveLayer::feedback('det_123', false))->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://api.activelayer.test/api/v1/feedback'
        && $request->data() === ['detection_id' => 'det_123', 'is_spam' => false]);
});

it('returns false when feedback fails', function () {
    Http::fake(['*/feedback' => Http::response([], 500)]);

    expect(ActiveLayer::feedback('det_123', true))->toBeFalse();
});

it('verifies the API key', function () {
    Http::fake(['*/verify' => Http::sequence()->push(['valid' => true])->pushStatus(401)]);

    expect(ActiveLayer::verify())->toBeTrue()
        ->and(ActiveLayer::verify())->toBeFalse();

    Http::assertSent(fn (Request $request) => $request->method() === 'GET');
});
