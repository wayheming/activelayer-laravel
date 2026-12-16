<?php

use ActiveLayer\Laravel\Signals\SignalsReader;

it('returns nothing for a form without the signal fields', function () {
    expect(app(SignalsReader::class)->context(['email' => 'jane@example.com']))->toBe([]);
});

it('reads the fixture payload into the context', function () {
    $context = app(SignalsReader::class)->context($this->signalFields());

    expect($context['environment_signals']['navigator']['webdriver'])->toBeFalse()
        ->and($context['environment_signals']['screen']['width'])->toBe(1440)
        ->and($context['behavioral_signals']['keyboard']['keypress_count'])->toBe(142)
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

it('ignores malformed and oversized payloads', function () {
    config(['activelayer.signals.max_bytes' => 64]);

    $context = app(SignalsReader::class)->context([
        'activelayer_env_signals' => '{not json',
        'activelayer_behavioral_signals' => json_encode(['padding' => str_repeat('x', 100)]),
    ]);

    expect($context)->not->toHaveKey('environment_signals')
        ->and($context)->not->toHaveKey('behavioral_signals');
});

it('drops values that are too deep or not scalar', function () {
    $deep = ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => ['g' => 'too deep']]]]]], 'ok' => 1];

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

it('returns nothing when signals are disabled', function () {
    config(['activelayer.signals.enabled' => false]);

    expect(app(SignalsReader::class)->context($this->signalFields()))->toBe([]);
});

it('strips the signal fields from input', function () {
    $input = app(SignalsReader::class)->strip(['email' => 'jane@example.com'] + $this->signalFields());

    expect($input)->toBe(['email' => 'jane@example.com']);
});
