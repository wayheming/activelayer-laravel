<?php

use ActiveLayer\Laravel\Contracts\IpResolver;
use ActiveLayer\Laravel\Facades\ActiveLayer;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware([TrustProxies::class, 'activelayer.protect'])->post('/contact', fn () => 'ok');
});

afterEach(function () {
    TrustProxies::flushState();
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
});

it('sends the remote address without proxies', function () {
    $fake = ActiveLayer::fake();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->post('/contact', ['message' => 'Hello'])
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '198.51.100.20');
});

it('ignores forwarded headers from untrusted proxies', function () {
    $fake = ActiveLayer::fake();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
        ->post('/contact', ['message' => 'Hello'])
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '198.51.100.20');
});

it('sends the real client IP behind a trusted proxy', function () {
    TrustProxies::at('10.0.0.1');

    $fake = ActiveLayer::fake();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7, 10.0.0.1'])
        ->post('/contact', ['message' => 'Hello'])
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '203.0.113.7');
});

it('sends the real client IP behind a chain of trusted proxies', function () {
    TrustProxies::at(['10.0.0.0/8', '172.16.0.0/12']);

    $fake = ActiveLayer::fake();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders(['X-Forwarded-For' => '2001:db8::7, 172.16.4.4'])
        ->post('/contact', ['message' => 'Hello'])
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '2001:db8::7');
});

it('uses a custom IP resolver', function () {
    config(['activelayer.ip_resolver' => HeaderIpResolver::class]);

    $fake = ActiveLayer::fake();

    $this->withHeaders(['X-Real-Client-IP' => '203.0.113.99'])
        ->post('/contact', ['message' => 'Hello'])
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '203.0.113.99');
});

it('falls back to Request::ip() when a custom resolver finds nothing usable', function (array $headers) {
    config(['activelayer.ip_resolver' => HeaderIpResolver::class]);

    $fake = ActiveLayer::fake();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->withHeaders($headers)
        ->post('/contact', ['message' => 'Hello'])
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '198.51.100.20');
})->with([
    'header missing' => [[]],
    'header is not an IP address' => [['X-Real-Client-IP' => 'spoofed, <script>']],
    'header is empty' => [['X-Real-Client-IP' => '']],
]);

it('still respects trusted proxies in the fallback', function () {
    config(['activelayer.ip_resolver' => HeaderIpResolver::class]);
    TrustProxies::at('10.0.0.1');

    $fake = ActiveLayer::fake();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
        ->post('/contact', ['message' => 'Hello'])
        ->assertOk();

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '203.0.113.7');
});

it('keeps an IP passed explicitly', function () {
    $fake = ActiveLayer::fake();

    ActiveLayer::check(['message' => 'Hello', 'ip' => '203.0.113.50']);

    $fake->assertChecked(fn (array $submission) => $submission['ip'] === '203.0.113.50');
});

/**
 * A resolver that returns the header as it is, without a fallback of its own.
 */
class HeaderIpResolver implements IpResolver
{
    public function resolve(Request $request): ?string
    {
        return $request->header('X-Real-Client-IP');
    }
}
