<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class EncryptPrivateResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! config('https.encrypt_responses') || ! $response->isSuccessful()) {
            return $response;
        }

        if (! $response->headers->has('X-Inertia')) {
            return $response;
        }

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return $response;
        }

        $sealed = self::seal($content);
        $response->headers->set('X-Feria-Response-Key', $sealed['key']);
        unset($sealed['key']);
        $response->setContent(json_encode($sealed, JSON_THROW_ON_ERROR));
        $response->headers->set('Content-Type', 'application/json; charset=UTF-8');
        $response->headers->set('X-Feria-Encrypted', '1');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->remove('Content-Length');

        return $response;
    }

    public static function sealInitialPage(Request $request, array $page): array
    {
        $sealed = self::seal(json_encode($page, JSON_THROW_ON_ERROR));
        $sealed['ticket'] = Crypt::encryptString(json_encode([
            'key' => $sealed['key'],
            'session' => hash('sha256', $request->session()->getId()),
            'expires' => time() + 120,
        ], JSON_THROW_ON_ERROR));
        unset($sealed['key']);

        return $sealed;
    }

    public function initialPageKey(Request $request): Response
    {
        abort_unless(config('https.encrypt_responses'), 404);
        $ticket = $request->validate(['ticket' => 'required|string|max:2048'])['ticket'];

        try {
            $payload = json_decode(Crypt::decryptString($ticket), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException) {
            abort(403);
        }

        abort_unless(
            isset($payload['key'], $payload['session'], $payload['expires'])
            && $payload['expires'] >= time()
            && hash_equals($payload['session'], hash('sha256', $request->session()->getId())),
            403
        );

        return response()->noContent(204, ['Cache-Control' => 'private, no-store', 'X-Feria-Response-Key' => $payload['key']]);
    }

    private static function seal(string $content): array
    {
        $key = random_bytes(32);
        $iv = random_bytes(12);
        $encrypted = openssl_encrypt($content, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($encrypted === false) {
            throw new RuntimeException('No se pudo cifrar la respuesta privada.');
        }

        return [
            'key' => base64_encode($key),
            'iv' => base64_encode($iv),
            'ciphertext' => base64_encode($encrypted.$tag),
        ];
    }
}
