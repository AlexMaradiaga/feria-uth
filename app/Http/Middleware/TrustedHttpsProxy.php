<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

final class TrustedHttpsProxy extends TrustProxies
{
    protected function proxies()
    {
        return config('https.proxies');
    }

    protected function headers()
    {
        return Request::HEADER_X_FORWARDED_PROTO;
    }
}
