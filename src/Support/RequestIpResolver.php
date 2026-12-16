<?php

namespace ActiveLayer\Laravel\Support;

use ActiveLayer\Laravel\Contracts\IpResolver;
use Illuminate\Http\Request;

/**
 * Resolves the client IP with Request::ip().
 *
 * Request::ip() honours the proxies and headers configured through Laravel's
 * TrustProxies middleware, so the real visitor IP is returned behind load
 * balancers and CDNs once those proxies are trusted.
 */
class RequestIpResolver implements IpResolver
{
    public function resolve(Request $request): ?string
    {
        return $request->ip();
    }
}
