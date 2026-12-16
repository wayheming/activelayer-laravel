<?php

namespace ActiveLayer\Laravel\Facades;

use ActiveLayer\Laravel\ActiveLayer as ActiveLayerClient;
use ActiveLayer\Laravel\Testing\ActiveLayerFake;
use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Support\Facades\Facade;

/**
 * @method static Verdict check(array<string, mixed> $submission)
 * @method static Verdict checkInput(array<array-key, mixed> $input, array<string, string|list<string>>|null $fields = null, ?string $type = null, array<string, mixed> $context = [], ?\Illuminate\Http\Request $request = null)
 * @method static Verdict checkRequest(\Illuminate\Http\Request $request, array<string, string|list<string>>|null $fields = null, ?string $type = null, array<string, mixed> $context = [])
 * @method static bool feedback(string $detectionId, bool $isSpam)
 * @method static bool verify()
 * @method static bool isConfigured()
 * @method static bool isEnabled()
 * @method static \ActiveLayer\Laravel\SubmissionFactory submissions()
 *
 * @see ActiveLayerClient
 * @see ActiveLayerFake
 */
class ActiveLayer extends Facade
{
    /**
     * Replace the client with a fake that returns set verdicts.
     *
     * Pass true for spam, false (the default) for clean, a Verdict, or a
     * closure that receives the submission and returns a bool or a Verdict.
     *
     * @param  bool|Verdict|Closure(array<string, mixed>): (bool|Verdict)  $verdict
     */
    public static function fake(bool|Verdict|Closure $verdict = false): ActiveLayerFake
    {
        /** @var ActiveLayerFake $fake */
        $fake = static::getFacadeApplication()?->make(ActiveLayerFake::class);

        $fake->respondWith($verdict);

        static::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return ActiveLayerClient::class;
    }
}
