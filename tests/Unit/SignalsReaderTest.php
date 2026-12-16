<?php

use ActiveLayer\Laravel\Signals\SignalsReader;

function nowMs(): int
{
    return (int) (microtime(true) * 1000);
}

it('returns nothing for a form without the signal fields', function () {
    expect(app(SignalsReader::class)->context(['email' => 'jane@example.com']))->toBe([]);
});

it('reads the fixture payload into the context', function () {
    $context = app(SignalsReader::class)->context($this->signalFields());

    expect($context['environment_signals']['webdriver'])->toBeFalse()
        ->and($context['environment_signals']['screen_width'])->toBe(1440)
        ->and($context['behavioral_signals']['keypress_count'])->toBe(142)
        ->and($context['honeypot_signals']['honeypot_filled'])->toBeFalse()
        ->and($context['honeypot_signals']['honeypot_value'])->toBe('')
        ->and($context['signal_integrity'])->toBe([
            'environment' => 'ok',
            'behavioral' => 'ok',
            'honeypot' => 'present',
        ]);
});

it('reports a filled honeypot', function () {
    $context = app(SignalsReader::class)->context(['al_hp_email' => ' bot@spam.test ']);

    expect($context['honeypot_signals']['honeypot_filled'])->toBeTrue()
        ->and($context['honeypot_signals']['honeypot_value'])->toBe('bot@spam.test')
        ->and($context['signal_integrity'])->toBe([
            'environment' => 'absent',
            'behavioral' => 'absent',
            'honeypot' => 'present',
        ]);
});

it('treats a non-scalar honeypot as filled', function () {
    $context = app(SignalsReader::class)->context(['al_hp_email' => ['x']]);

    expect($context['honeypot_signals']['honeypot_filled'])->toBeTrue();
});

it('reports fields that arrived empty, as when no script ran', function () {
    $context = app(SignalsReader::class)->context([
        'activelayer_env_signals' => null,
        'activelayer_behavioral_signals' => '',
        'al_hp_email' => null,
    ]);

    expect($context)->not->toHaveKey('environment_signals')
        ->and($context)->not->toHaveKey('behavioral_signals')
        ->and($context['signal_integrity'])->toBe([
            'environment' => 'empty',
            'behavioral' => 'empty',
            'honeypot' => 'present',
        ]);
});

it('does not report a discarded payload as ok', function (string|array $environment, string|array $behavioral) {
    config(['activelayer.signals.max_bytes' => 200]);

    $context = app(SignalsReader::class)->context([
        'activelayer_env_signals' => $environment,
        'activelayer_behavioral_signals' => $behavioral,
        'al_hp_email' => '',
    ]);

    expect($context)->not->toHaveKey('environment_signals')
        ->and($context)->not->toHaveKey('behavioral_signals')
        ->and($context['signal_integrity'])->toBe([
            'environment' => 'invalid',
            'behavioral' => 'invalid',
            'honeypot' => 'present',
        ]);
})->with([
    'malformed JSON' => ['{not json', '[1,'],
    'JSON that is not an object' => ['"text"', '42'],
    'oversized' => [
        fn () => json_encode(['check_timestamp' => nowMs(), 'padding' => str_repeat('x', 300)]),
        fn () => json_encode(['form_submit' => nowMs(), 'padding' => str_repeat('x', 300)]),
    ],
    'nothing usable left after sanitizing' => [['a' => new stdClass], ['b' => new stdClass]],
    'empty object' => ['{}', '{}'],
    'no timestamps' => ['{"webdriver":false}', '{"keypress_count":3}'],
    'older than an hour' => [
        fn () => json_encode(['check_timestamp' => nowMs() - 3_700_000]),
        fn () => json_encode(['form_submit' => nowMs() - 3_700_000]),
    ],
    'from the future' => [
        fn () => json_encode(['check_timestamp' => nowMs() + 60_000]),
        fn () => json_encode(['form_submit' => nowMs() + 60_000]),
    ],
    'typing began after the submit' => [
        fn () => json_encode(['check_timestamp' => 0]),
        fn () => json_encode(['form_submit' => nowMs() - 1000, 'input_begin' => nowMs() - 500]),
    ],
]);

it('accepts timestamps three seconds ahead of the server clock in both readers', function () {
    $context = app(SignalsReader::class)->context($this->signalFields(
        environment: ['check_timestamp' => 3000],
        behavioral: ['form_submit' => 3000],
    ));

    expect($context['signal_integrity'])->toBe(['environment' => 'ok', 'behavioral' => 'ok', 'honeypot' => 'present'])
        ->and($context)->toHaveKeys(['environment_signals', 'behavioral_signals']);
});

it('rejects timestamps beyond the five second skew window in both readers', function () {
    $context = app(SignalsReader::class)->context($this->signalFields(
        environment: ['check_timestamp' => 8000],
        behavioral: ['form_submit' => 8000],
    ));

    expect($context['signal_integrity'])->toBe(['environment' => 'invalid', 'behavioral' => 'invalid', 'honeypot' => 'present']);
});

it('drops values that are too deep or not scalar', function () {
    $deep = ['check_timestamp' => nowMs(), 'a' => ['b' => ['c' => ['d' => ['e' => ['f' => ['g' => 'too deep']]]]]], 'ok' => 1];

    $context = app(SignalsReader::class)->context(['activelayer_env_signals' => $deep]);

    expect($context['environment_signals']['ok'])->toBe(1)
        ->and(json_encode($context['environment_signals']))->not->toContain('too deep');
});

it('reports missing fields as absent when signals are required', function () {
    config(['activelayer.signals.required' => true]);

    expect(app(SignalsReader::class)->context([])['signal_integrity'])->toBe([
        'environment' => 'absent',
        'behavioral' => 'absent',
        'honeypot' => 'absent',
    ]);
});

it('keeps the script collectors neutral while the script is not installed', function () {
    config(['activelayer.signals.script_url' => null, 'activelayer.signals.required' => true]);

    // Even a posted payload is ignored: nothing on the page could have produced it.
    $context = app(SignalsReader::class)->context($this->signalFields());

    expect($context)->not->toHaveKey('environment_signals')
        ->and($context)->not->toHaveKey('behavioral_signals')
        ->and($context['signal_integrity'])->toBe(['honeypot' => 'present']);

    expect(app(SignalsReader::class)->context([])['signal_integrity'])->toBe(['honeypot' => 'absent']);
});

it('leaves a collector that is switched off out of the report', function () {
    config(['activelayer.signals.collectors.behavioral' => false, 'activelayer.signals.collectors.honeypot' => false]);

    $context = app(SignalsReader::class)->context($this->signalFields());

    expect($context)->not->toHaveKey('behavioral_signals')
        ->and($context)->not->toHaveKey('honeypot_signals')
        ->and($context['signal_integrity'])->toBe(['environment' => 'ok']);
});

it('returns nothing when signals are disabled', function () {
    config(['activelayer.signals.enabled' => false]);

    expect(app(SignalsReader::class)->context($this->signalFields()))->toBe([]);
});

it('strips the signal fields from input', function () {
    $input = app(SignalsReader::class)->strip(['email' => 'jane@example.com'] + $this->signalFields());

    expect($input)->toBe(['email' => 'jane@example.com']);
});
