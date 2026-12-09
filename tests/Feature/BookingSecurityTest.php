<?php

namespace Tests\Feature;

use App\Models\Barber;
use App\Models\Service;
use App\Services\BookingSandboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_cooldown_blocks_rapid_bot_reset_loops_with_http_429(): void
    {
        config(['booking.reset_cooldown_seconds' => 10]);
        $headers = ['X-Sandbox-Token' => 'SBX-BOT-RESET'];

        $this->postJson('/api/booking/reset', [], $headers)
            ->assertOk()
            ->assertJsonPath('meta.action', 'RESET-DEMO');

        $this->postJson('/api/booking/reset', [], $headers)
            ->assertStatus(429)
            ->assertJsonPath('meta.action', 'COOLDOWN-429');
    }

    public function test_booking_rate_limiter_blocks_bot_floods_with_http_429(): void
    {
        config([
            'booking.rate_limits.create_per_minute' => 2,
            'booking.rate_limits.api_write_per_minute' => 10,
        ]);

        $headers = ['X-Sandbox-Token' => 'SBX-BOT-FLOOD'];
        $state = $this->getJson('/api/booking/state', $headers)->assertOk();
        $activeDate = (string) $state->json('data.state.active_date');

        $andi = Barber::where('sandbox_token', 'SBX-BOT-FLOOD')->where('chair_code', 'CHAIR 01')->firstOrFail();
        $service = Service::where('sandbox_token', 'SBX-BOT-FLOOD')->firstOrFail();

        $payload = [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Bot Tester',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
        ];

        $this->postJson('/api/booking/store', $payload, $headers)->assertCreated();
        $this->postJson('/api/booking/store', $payload, $headers)->assertStatus(409);

        // 3rd request within 1 minute from same IP is rate-limited
        $this->postJson('/api/booking/store', $payload, $headers)
            ->assertStatus(429)
            ->assertJsonPath('meta.action', 'RATE-LIMITED');
    }

    public function test_cross_sandbox_idor_attempt_is_rejected_with_http_422(): void
    {
        $this->getJson('/api/booking/state', ['X-Sandbox-Token' => 'SBX-ALPHA'])->assertOk();
        $stateBeta = $this->getJson('/api/booking/state', ['X-Sandbox-Token' => 'SBX-BETA'])->assertOk();
        $activeDate = (string) $stateBeta->json('data.state.active_date');

        $alphaBarber = Barber::where('sandbox_token', 'SBX-ALPHA')->firstOrFail();
        $betaService = Service::where('sandbox_token', 'SBX-BETA')->firstOrFail();

        // Sandbox BETA tries to book using Sandbox ALPHA's barber_id
        $this->postJson('/api/booking/store', [
            'barber_id' => $alphaBarber->id,
            'service_id' => $betaService->id,
            'customer_name' => 'Cross Sandbox Intruder',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
        ], ['X-Sandbox-Token' => 'SBX-BETA'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'INVALID_SANDBOX_ENTITY');
    }

    public function test_cookieless_bot_get_flood_caps_distinct_sandboxes_per_ip(): void
    {
        config(['booking.max_new_sandboxes_per_ip' => 2]);

        for ($i = 0; $i < 5; $i++) {
            $this->flushSession();
            $this->get('/')->assertOk();
        }

        $distinctSandboxes = Barber::query()->distinct('sandbox_token')->count('sandbox_token');
        $this->assertLessThanOrEqual(2, $distinctSandboxes);
    }

    public function test_prune_sandboxes_command_removes_expired_sandboxes(): void
    {
        $sandbox = app(BookingSandboxService::class);
        $sandbox->ensureSeeded('SBX-EXPIRED');
        $sandbox->ensureSeeded('SBX-FRESH');

        DB::table('barbers')
            ->where('sandbox_token', 'SBX-EXPIRED')
            ->update(['updated_at' => now()->subHours(48)]);

        $this->artisan('booking:prune-sandboxes', ['--hours' => 24])
            ->assertSuccessful();

        $this->assertDatabaseMissing('barbers', ['sandbox_token' => 'SBX-EXPIRED']);
        $this->assertDatabaseHas('barbers', ['sandbox_token' => 'SBX-FRESH']);
    }

    public function test_prune_sandboxes_enforces_max_active_sandboxes_cap(): void
    {
        config(['booking.max_active_sandboxes' => 5]);
        $sandbox = app(BookingSandboxService::class);

        for ($i = 1; $i <= 7; $i++) {
            $token = "SBX-CAP-{$i}";
            $sandbox->ensureSeeded($token);

            DB::table('barbers')
                ->where('sandbox_token', $token)
                ->update(['updated_at' => now()->subMinutes(10 - $i)]);
        }

        $deleted = $sandbox->pruneStaleSandboxes(force: true, ttlHours: 24);

        $this->assertSame(2, $deleted);
        $this->assertDatabaseMissing('barbers', ['sandbox_token' => 'SBX-CAP-1']);
        $this->assertDatabaseMissing('barbers', ['sandbox_token' => 'SBX-CAP-2']);
        $this->assertDatabaseHas('barbers', ['sandbox_token' => 'SBX-CAP-7']);
    }
}
