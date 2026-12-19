<?php

use App\Http\Middleware\EncryptPrivateResponse;
use App\Http\Middleware\FairAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecureHeaders;
use App\Http\Middleware\TrustedHttpsProxy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->append([EncryptPrivateResponse::class, SecureHeaders::class]);
        $middleware->alias(['rol' => FairAccess::class]);
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, TrustedHttpsProxy::class);
        $middleware->trustHosts(at: fn () => [preg_quote((string) parse_url(config('app.url'), PHP_URL_HOST))], subdomains: false);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

