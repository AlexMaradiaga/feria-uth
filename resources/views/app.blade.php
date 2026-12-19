<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f172a">
    <link rel="icon" type="image/png" sizes="32x32" href="/uth-icons/uth-32.png">
    <link rel="apple-touch-icon" href="/uth-icons/uth-180.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Feria del Ingenio UTH</title>
    @if (config('https.encrypt_responses'))
        @php($vite = clone app(\Illuminate\Foundation\Vite::class))
        {{ $vite->createAssetPathsUsing(fn ($path) => '/'.ltrim($path, '/'))('resources/js/app.js') }}
    @else
        @vite(['resources/js/app.js'])
        @inertiaHead
    @endif
</head>
<body>
    @if (config('https.encrypt_responses'))
        <div id="app" data-encrypted-page="{{ json_encode(\App\Http\Middleware\EncryptPrivateResponse::sealInitialPage(request(), $page), JSON_THROW_ON_ERROR) }}"></div>
    @else
        @inertia
    @endif
</body>
</html>
