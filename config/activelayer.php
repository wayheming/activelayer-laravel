<?php

use ActiveLayer\Laravel\Responders\RedirectBackResponder;
use ActiveLayer\Laravel\Support\RequestIpResolver;

return [

    /*
    |--------------------------------------------------------------------------
    | API key
    |--------------------------------------------------------------------------
    |
    | The project API key from your ActiveLayer dashboard. Without a key the
    | package skips every check and lets submissions through.
    |
    */

    'key' => env('ACTIVELAYER_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Turn spam checks off without removing the rule or middleware, for example
    | in local development.
    |
    */

    'enabled' => (bool) env('ACTIVELAYER_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | API connection
    |--------------------------------------------------------------------------
    |
    | The timeout is in seconds and covers the whole request. Retries are off
    | by default so a slow API never holds up a form submission.
    |
    */

    'base_url' => env('ACTIVELAYER_BASE_URL', 'https://api.activelayer.com/api/v1'),

    'timeout' => (float) env('ACTIVELAYER_TIMEOUT', 2.0),

    'connect_timeout' => (float) env('ACTIVELAYER_CONNECT_TIMEOUT', 2.0),

    'retries' => (int) env('ACTIVELAYER_RETRIES', 0),

    'retry_delay' => (int) env('ACTIVELAYER_RETRY_DELAY', 100),

    /*
    |--------------------------------------------------------------------------
    | Fail open
    |--------------------------------------------------------------------------
    |
    | When the API times out or returns an error, the submission is let through
    | and the failure is logged. Set this to false to have the client throw an
    | ActiveLayerException instead.
    |
    */

    'fail_open' => (bool) env('ACTIVELAYER_FAIL_OPEN', true),

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | The log channel for API failures. Null uses the default channel.
    |
    */

    'log_channel' => env('ACTIVELAYER_LOG_CHANNEL'),

    /*
    |--------------------------------------------------------------------------
    | Field map defaults
    |--------------------------------------------------------------------------
    |
    | Maps the API fields (keys) to your form input names (values). The rule,
    | the middleware and the Livewire trait use this map when you do not pass
    | one. A value may be a list of inputs: they are joined with new lines.
    |
    */

    'fields' => [
        'email' => 'email',
        'name' => 'name',
        'message' => 'message',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default submission type
    |--------------------------------------------------------------------------
    |
    | One of: form, comment, user_registration, review.
    |
    */

    'type' => 'form',

    /*
    |--------------------------------------------------------------------------
    | Website URL
    |--------------------------------------------------------------------------
    |
    | The site the submission belongs to. Null falls back to app.url.
    |
    */

    'website_url' => env('ACTIVELAYER_WEBSITE_URL'),

    /*
    |--------------------------------------------------------------------------
    | IP resolver
    |--------------------------------------------------------------------------
    |
    | The class that resolves the visitor's IP address. The default reads
    | $request->ip(), which respects Laravel's TrustProxies middleware. Behind a
    | load balancer or Cloudflare you MUST configure trusted proxies, otherwise
    | every visitor is reported with the proxy's IP address. A wrong IP is the
    | most likely source of false positives.
    |
    | A custom resolver implements ActiveLayer\Laravel\Contracts\IpResolver.
    |
    */

    'ip_resolver' => RequestIpResolver::class,

    /*
    |--------------------------------------------------------------------------
    | Spam responder
    |--------------------------------------------------------------------------
    |
    | What the middleware does with a spam submission. Shipped responders:
    | RedirectBackResponder (redirect back with errors, 422 for JSON requests),
    | UnprocessableResponder (always a 422) and SilentAcceptResponder (pretend
    | the submission was accepted). A custom responder implements
    | ActiveLayer\Laravel\Contracts\SpamResponder.
    |
    */

    'responder' => RedirectBackResponder::class,

    // The error bag key used by the responders and the Livewire trait.
    'error_key' => 'spam',

    /*
    |--------------------------------------------------------------------------
    | Client signals
    |--------------------------------------------------------------------------
    |
    | <x-activelayer-signals /> renders hidden fields that the client-signals
    | script fills in, and a honeypot. The rule and middleware read them into
    | the request context. "script_url" overrides the published asset URL.
    |
    | The environment and behavioral collectors need the script: until it is
    | published (or "script_url" is set) they are not rendered, read or
    | reported. Switch single collectors off under "collectors".
    |
    | Set "required" to true only when every protected form renders the
    | component: missing fields are then reported to the API.
    |
    */

    'signals' => [
        'enabled' => (bool) env('ACTIVELAYER_SIGNALS', true),
        'collectors' => [
            'environment' => true,
            'behavioral' => true,
            'honeypot' => true,
        ],
        'required' => false,
        'script_url' => env('ACTIVELAYER_SIGNALS_SCRIPT_URL'),

        // The fields are kept off screen with inline styles. Under a Content
        // Security Policy that forbids inline styles, set this to false and
        // load the published stylesheet (see the README).
        'inline_styles' => (bool) env('ACTIVELAYER_SIGNALS_INLINE_STYLES', true),
        'stylesheet_url' => env('ACTIVELAYER_SIGNALS_STYLESHEET_URL'),

        'max_bytes' => 65536,
    ],

];
