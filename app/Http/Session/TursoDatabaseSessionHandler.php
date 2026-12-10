<?php

namespace App\Http\Session;

use Illuminate\Session\DatabaseSessionHandler;

final class TursoDatabaseSessionHandler extends DatabaseSessionHandler
{
    public function read($sessionId): string|false
    {
        // Keep Laravel's base64 payload intact through libSQL's blob decoder.
        // The prefix exists only in the result, so existing sessions remain readable.
        $prefix = 'feria-session:';
        $session = $this->getQuery()
            ->select('last_activity')
            ->selectRaw('(? || payload) AS payload', [$prefix])
            ->find($sessionId);

        if ($session === null) {
            return '';
        }

        $this->exists = true;

        return $this->expired($session) ? '' : base64_decode(substr($session->payload, strlen($prefix)), true);
    }
}
