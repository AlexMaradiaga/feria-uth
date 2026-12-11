<?php

namespace Tests\Feature;

use App\Http\Session\TursoDatabaseSessionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TursoSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_payload_survives_the_libsql_decoder_without_changing_stored_rows(): void
    {
        $id = Str::random(40);
        $encrypted = Crypt::encrypt(serialize(['_token' => Str::random(40)]));
        $stored = base64_encode($encrypted);
        $db = DB::connection();
        $db->table('sessions')->insert(['id' => $id, 'payload' => $stored, 'last_activity' => now()->timestamp]);

        $decoded = \decodeDoubleBase64Rows([['payload' => $stored]])[0]['payload'];
        $this->assertSame($encrypted, base64_decode($decoded));
        $json = json_encode(["criterio"]);
        $this->assertSame($json, \decodeDoubleBase64Rows([["rubrica" => $json]])[0]["rubrica"]);

        $prefix = 'feria-session:';
        $selected = $db->table('sessions')->selectRaw('(? || payload) AS payload', [$prefix])->find($id);
        $this->assertSame($prefix.$stored, \decodeDoubleBase64Rows([(array) $selected])[0]['payload']);

        $handler = new TursoDatabaseSessionHandler($db, 'sessions', 60, $this->app);
        $this->assertSame($encrypted, $handler->read($id));
        $db->table('sessions')->where('id', $id)->update(['last_activity' => now()->subHours(2)->timestamp]);
        $this->assertSame('', $handler->read($id));
    }
}
