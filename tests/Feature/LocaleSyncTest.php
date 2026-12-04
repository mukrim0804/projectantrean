<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class LocaleSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_defaults_to_indonesian_locale(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="id">', false);
        $response->assertSee('Nama Pelanggan');
        $response->assertSee('Jadwal Operasional');
        $response->assertSee('Respon Server (HTTP)');
        $response->assertSee('Uji Double Booking (2 Req)');
    }

    public function test_query_param_lang_en_renders_english_and_sets_plain_shared_cookie(): void
    {
        $response = $this->get('/?lang=en');

        $response->assertOk();
        $response->assertSee('<html lang="en">', false);
        $response->assertSee('Customer Name');
        $response->assertSee('Operational Schedule');
        $response->assertSee('Server Response (HTTP)');
        $response->assertSee('Test Double Booking (2 Req)');
        $response->assertPlainCookie('mukrim_lang', 'en');
        $response->assertSessionHas('app_locale', 'en');

        $cookie = $this->findResponseCookie($response, 'mukrim_lang');
        $this->assertNotNull($cookie);
        $this->assertSame('en', $cookie->getValue());
        $this->assertSame('/', $cookie->getPath());
        $this->assertNull($cookie->getDomain());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
    }

    public function test_shared_unencrypted_cookie_renders_english_automatically(): void
    {
        $response = $this->withUnencryptedCookie('mukrim_lang', 'en')
            ->withSession(['app_locale' => 'id'])
            ->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="en">', false);
        $response->assertSee('Customer Name');
        $response->assertSee('Server Response (HTTP)');
        $response->assertSessionHas('app_locale', 'en');

        $stateRes = $this->withUnencryptedCookie('mukrim_lang', 'en')
            ->getJson('/booking/state')
            ->assertOk();

        $stateRes->assertJsonPath('data.state.dates.0.short_label', 'Today')
            ->assertJsonPath('data.state.dates.1.short_label', 'Tomorrow');
    }

    public function test_lang_switch_route_switches_back_to_id_sets_plain_cookie_and_strips_lang_query(): void
    {
        $response = $this->withUnencryptedCookie('mukrim_lang', 'en')
            ->from('http://localhost/?date=2026-05-01&lang=en')
            ->get('/lang/id');

        $response->assertRedirect('http://localhost/?date=2026-05-01');
        $response->assertPlainCookie('mukrim_lang', 'id');
        $response->assertSessionHas('app_locale', 'id');

        $followUp = $this->withUnencryptedCookie('mukrim_lang', 'id')->get('/');
        $followUp->assertOk();
        $followUp->assertSee('<html lang="id">', false);
        $followUp->assertSee('Nama Pelanggan');
    }

    public function test_subdomain_host_sets_dot_root_domain_on_shared_cookie(): void
    {
        $response = $this->get('https://antrean.mukrim.my.id/?lang=en');

        $response->assertOk();
        $cookie = $this->findResponseCookie($response, 'mukrim_lang');
        $this->assertNotNull($cookie);
        $this->assertSame('en', $cookie->getValue());
        $this->assertSame('.mukrim.my.id', $cookie->getDomain());
        $this->assertTrue($cookie->isSecure());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
    }

    public function test_unsupported_locale_route_returns_404(): void
    {
        $this->get('/lang/fr')->assertNotFound();
    }

    private function findResponseCookie(\Illuminate\Testing\TestResponse $response, string $name): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }
}
