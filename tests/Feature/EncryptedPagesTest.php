<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EncryptedPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_navigation_returns_an_encrypted_inertia_page(): void
    {
        config(['https.encrypt_responses' => true]);
        $admin = User::factory()->create(['rol' => 'admin']);
        $judge = User::factory()->create(['rol' => 'judge']);

        $response = $this->actingAs($admin)->get('/admin/jurados', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        ]);

        $response->assertOk()->assertHeader('X-Feria-Encrypted', '1')->assertDontSee($judge->email);
        $page = $this->openEnvelope($response->json(), $response->headers->get('X-Feria-Response-Key'));
        $this->assertSame('Judges', $page['component']);
        $this->assertSame($judge->email, $page['props']['judges'][0]['email']);
    }

    public function test_initial_page_uses_relative_assets_and_a_session_bound_ticket(): void
    {
        config(['https.encrypt_responses' => true]);
        $response = $this->get('/ingresar')->assertOk()->assertDontSee('data-page=');
        $html = $response->getContent();
        $this->assertStringContainsString('src="/build/assets/', $html);
        $this->assertSame(1, preg_match('/data-encrypted-page="([^"]+)"/', $html, $matches));
        $envelope = json_decode(html_entity_decode($matches[1]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('key', $envelope);
        $this->assertArrayNotHasKey('props', $envelope);

        $session = config('session.cookie');
        $this->withCookie($session, $response->getCookie($session)->getValue());
        $key = $this->withCredentials()->postJson('/_feria/initial-page-key', ['ticket' => $envelope['ticket']])
            ->assertNoContent()->headers->get('X-Feria-Response-Key');
        $this->assertSame('Access', $this->openEnvelope($envelope, $key)['component']);

        $this->withCookie($session, str_repeat('x', 40));
        $this->withCredentials()->postJson('/_feria/initial-page-key', ['ticket' => $envelope['ticket']])->assertForbidden();
    }

    private function openEnvelope(array $envelope, string $key): array
    {
        $payload = base64_decode($envelope['ciphertext']);
        $plain = openssl_decrypt(
            substr($payload, 0, -16),
            'aes-256-gcm',
            base64_decode($key),
            OPENSSL_RAW_DATA,
            base64_decode($envelope['iv']),
            substr($payload, -16),
        );

        $this->assertIsString($plain);

        return json_decode($plain, true, flags: JSON_THROW_ON_ERROR);
    }
}
