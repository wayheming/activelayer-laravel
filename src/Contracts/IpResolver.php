<?php

namespace ActiveLayer\Laravel\Contracts;

use Illuminate\Http\Request;

interface IpResolver
{
    /**
     * Resolve the visitor's IP address for the given request.
     */
    public function resolve(Request $request): ?string;
}
