<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return [
            ...parent::share($request),
            'account' => fn () => $request->user()?->only('name', 'rol'),
            'status' => fn () => $request->session()->get('status'),
        ];
    }
}

