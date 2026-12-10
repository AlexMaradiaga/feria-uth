<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\UriInterface;
use RuntimeException;

final class SourceDownload
{
    public static function get(string $url, callable $allowedHost, string $message): Response
    {
        $validate = static function (UriInterface $uri) use ($allowedHost, $message): void {
            if ($uri->getScheme() !== 'https' || $uri->getPort() !== null || $uri->getUserInfo() !== ''
                || ! $allowedHost(strtolower($uri->getHost()))) {
                throw new RuntimeException($message);
            }
        };
        $validate(new \GuzzleHttp\Psr7\Uri($url));
        try {
            return Http::timeout(25)->withOptions([
                'stream' => true,
                'allow_redirects' => [
                    'max' => 4,
                    'protocols' => ['https'],
                    'on_redirect' => static fn ($request, $response, UriInterface $uri) => $validate($uri),
                ],
            ])->get($url);
        } catch (ConnectionException | \GuzzleHttp\Exception\TooManyRedirectsException) {
            throw new RuntimeException($message);
        }
    }

    public static function body(Response $response, string $message): string
    {
        if (! $response->ok()) {
            throw new RuntimeException($message);
        }

        $stream = $response->toPsrResponse()->getBody();
        try {
            $limit = 10 * 1024 * 1024;
            $body = \GuzzleHttp\Psr7\Utils::copyToString($stream, $limit + 1);
        } finally {
            $stream->close();
        }
        if ($body === '' || strlen($body) > $limit) {
            throw new RuntimeException($message);
        }

        return $body;
    }
}
