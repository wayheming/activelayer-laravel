<?php

use ActiveLayer\Laravel\Facades\ActiveLayer;
use Illuminate\Support\Facades\Validator;

/**
 * The payload the package builds, normalized to the API schema.
 *
 * @return array<string, mixed>
 */
function contractPayload(object $test): array
{
    $fake = ActiveLayer::fake();

    ActiveLayer::checkInput(
        ['email' => 'jane@example.com', 'name' => 'Jane', 'message' => str_repeat('Hello ', 5000)] + $test->signalFields(),
        context: [
            'form_id' => 42,
            'form_name' => 'Contact form',
            'post_id' => 1337,
            'post_title' => str_repeat('t', 1500),
            'post_url' => 'https://example.test/posts/1337',
            'post_type' => 'post',
            'comment_type' => 'comment',
            'site_url' => 'https://example.test',
            'signals_stripped' => 'true',
            'locale' => str_repeat('x', 900),
            'attempt' => 3,
            'is_member' => true,
            'tags' => ['a', 'b'],
            'object' => new stdClass,
            'nothing' => null,
        ],
    );

    return $fake->checks()[0]['submission'];
}

it('normalizes context values to the API schema', function () {
    $context = contractPayload($this)['context'];

    expect($context['form_id'])->toBe('42')
        ->and($context['post_id'])->toBe('1337')
        ->and(mb_strlen($context['post_title']))->toBe(1000)
        ->and($context['signals_stripped'])->toBeTrue()
        ->and(mb_strlen($context['locale']))->toBe(500)
        ->and($context['attempt'])->toBe(3)
        ->and($context['is_member'])->toBeTrue()
        ->and($context['tags'])->toBe(['a', 'b'])
        ->and($context)->not->toHaveKey('object')
        ->and($context)->not->toHaveKey('nothing')
        ->and($context['signal_integrity'])->toBe(['environment' => 'ok', 'behavioral' => 'ok', 'honeypot' => 'present']);
});

it('drops context values of the wrong type', function () {
    $fake = ActiveLayer::fake();

    ActiveLayer::check(['message' => 'Hello', 'context' => [
        'form_id' => ['nested'],
        'honeypot_signals' => 'not-an-array',
        'signal_integrity' => ['environment' => ['x'], 'honeypot' => 'present'],
        'signals_stripped' => 'maybe',
    ]]);

    expect($fake->checks()[0]['submission']['context'])->toBe(['signal_integrity' => ['honeypot' => 'present']]);
});

/*
 * Validates the payload against the API's own request rules. The rules live in
 * the API's source, which is not part of this repository: point
 * ACTIVELAYER_API_REQUEST_RULES at its request class file to run this test.
 */
it('builds a payload the API request rules accept', function () {
    $file = (string) getenv('ACTIVELAYER_API_REQUEST_RULES');

    require_once $file;

    $class = collect(get_declared_classes())->last(fn (string $name) => str_ends_with($name, '\\SpamCheckRequest'));

    $payload = contractPayload($this);

    $validator = Validator::make($payload, (new $class)->rules());

    expect($validator->errors()->all())->toBe([])
        ->and($payload['context']['environment_signals'])->toBeArray()
        ->and($payload['context']['behavioral_signals'])->toBeArray();
})->skip(fn () => ! is_file((string) getenv('ACTIVELAYER_API_REQUEST_RULES')), 'ACTIVELAYER_API_REQUEST_RULES is not set.');
