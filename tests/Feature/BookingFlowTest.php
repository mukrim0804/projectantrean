<?php

namespace Tests\Feature;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Service;
use App\Services\BookingSandboxService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_auto_seeds_zero_auth_sandbox_with_andi_14_00_available(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Karta &amp; Co. Barbershop', false);
        $response->assertSee('Guest HR', false);
        $response->assertSee('bookings_barber_date_slot_unique', false);

        $this->assertDatabaseHas('barbers', ['name' => 'Andi Pratama', 'chair_code' => 'CHAIR 01']);
        $this->assertDatabaseHas('barbers', ['name' => 'Budi Santoso', 'chair_code' => 'CHAIR 02']);
        $this->assertDatabaseHas('services', ['name' => 'Heritage Cut & Wash', 'duration_mins' => 45]);
    }

    public function test_hr_40_second_scenario_book_14_00_returns_201_then_double_booking_returns_409_conflict(): void
    {
        $headers = ['X-Sandbox-Token' => 'SBX-HR-TEST'];

        $stateRes = $this->getJson('/api/booking/state', $headers)->assertOk();
        $activeDate = (string) $stateRes->json('data.state.active_date');

        $andi = Barber::where('sandbox_token', 'SBX-HR-TEST')
            ->where('chair_code', 'CHAIR 01')
            ->firstOrFail();
        $service = Service::where('sandbox_token', 'SBX-HR-TEST')->firstOrFail();

        // Step 1: HR books Andi at 14:00 -> HTTP 201 Created
        $firstResponse = $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Guest HR',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
            'request_tag' => 'REQ-1',
        ], $headers);

        $firstResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('http_status', 201)
            ->assertJsonPath('constraint_name', 'bookings_barber_date_slot_unique')
            ->assertJsonPath('data.booking.customer_name', 'Guest HR')
            ->assertJsonPath('data.booking.time_slot', '14:00')
            ->assertJsonPath('data.booking.status', 'confirmed');

        // Step 2: Double Booking attempt on the exact same (barber_id, booking_date, time_slot) -> HTTP 409 Conflict
        $conflictResponse = $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Pelanggan Paralel (#2)',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
            'request_tag' => 'REQ-2',
        ], $headers);

        $conflictResponse->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('http_status', 409)
            ->assertJsonPath('error_code', 'SLOT_ALREADY_BOOKED')
            ->assertJsonPath('conflict_source', 'DB_COMPOSITE_UNIQUE_INDEX')
            ->assertJsonPath('constraint_name', 'bookings_barber_date_slot_unique')
            ->assertJsonPath('data.existing_booking.customer_name', 'Guest HR');

        // Verify database strictly has only ONE row for (andi, activeDate, 14:00)
        $count = Booking::where('barber_id', $andi->id)
            ->where('booking_date', $activeDate)
            ->where('time_slot', '14:00')
            ->count();

        $this->assertSame(1, $count);
    }

    public function test_database_composite_unique_index_rejects_raw_duplicate_insert(): void
    {
        $sandbox = app(BookingSandboxService::class);
        $sandbox->ensureSeeded('SBX-RAW-UNIQUE');

        $barber = Barber::where('sandbox_token', 'SBX-RAW-UNIQUE')->firstOrFail();
        $service = Service::where('sandbox_token', 'SBX-RAW-UNIQUE')->firstOrFail();
        $futureDate = $sandbox->nowOperational()->copy()->addDays(2)->toDateString();

        Booking::create([
            'sandbox_token' => 'SBX-RAW-UNIQUE',
            'booking_code' => 'BRB-RAW1',
            'barber_id' => $barber->id,
            'service_id' => $service->id,
            'customer_name' => 'First Caller',
            'booking_date' => $futureDate,
            'time_slot' => '14:00',
            'status' => Booking::STATUS_CONFIRMED,
        ]);

        $this->expectException(QueryException::class);

        Booking::create([
            'sandbox_token' => 'SBX-RAW-UNIQUE',
            'booking_code' => 'BRB-RAW2',
            'barber_id' => $barber->id,
            'service_id' => $service->id,
            'customer_name' => 'Duplicate Caller',
            'booking_date' => $futureDate,
            'time_slot' => '14:00',
            'status' => Booking::STATUS_CONFIRMED,
        ]);
    }

    public function test_different_barbers_can_be_booked_on_the_same_date_and_time_slot(): void
    {
        $headers = ['X-Sandbox-Token' => 'SBX-MULTI-CHAIR'];
        $stateRes = $this->getJson('/api/booking/state', $headers)->assertOk();
        $futureDate = (string) $stateRes->json('data.state.dates.2.date');

        $andi = Barber::where('sandbox_token', 'SBX-MULTI-CHAIR')->where('chair_code', 'CHAIR 01')->firstOrFail();
        $budi = Barber::where('sandbox_token', 'SBX-MULTI-CHAIR')->where('chair_code', 'CHAIR 02')->firstOrFail();
        $service = Service::where('sandbox_token', 'SBX-MULTI-CHAIR')->firstOrFail();

        $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Guest A',
            'booking_date' => $futureDate,
            'time_slot' => '14:00',
        ], $headers)->assertCreated();

        $this->postJson('/api/booking/store', [
            'barber_id' => $budi->id,
            'service_id' => $service->id,
            'customer_name' => 'Guest B',
            'booking_date' => $futureDate,
            'time_slot' => '14:00',
        ], $headers)->assertCreated();
    }

    public function test_past_date_or_past_time_slot_is_rejected_with_http_422(): void
    {
        $headers = ['X-Sandbox-Token' => 'SBX-PAST-CHECK'];
        $this->getJson('/api/booking/state', $headers)->assertOk();

        $andi = Barber::where('sandbox_token', 'SBX-PAST-CHECK')->where('chair_code', 'CHAIR 01')->firstOrFail();
        $service = Service::where('sandbox_token', 'SBX-PAST-CHECK')->firstOrFail();
        $yesterday = app(BookingSandboxService::class)->nowOperational()->copy()->subDay()->toDateString();

        $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Guest HR',
            'booking_date' => $yesterday,
            'time_slot' => '10:00',
        ], $headers)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'PAST_TIME_SLOT');
    }

    public function test_cancel_booking_releases_unique_slot_and_reset_demo_restores_initial_state(): void
    {
        config(['booking.reset_cooldown_seconds' => 0]);
        $headers = ['X-Sandbox-Token' => 'SBX-RESET-FLOW'];

        $stateRes = $this->getJson('/api/booking/state', $headers)->assertOk();
        $activeDate = (string) $stateRes->json('data.state.active_date');
        $andi = Barber::where('sandbox_token', 'SBX-RESET-FLOW')->where('chair_code', 'CHAIR 01')->firstOrFail();
        $service = Service::where('sandbox_token', 'SBX-RESET-FLOW')->firstOrFail();

        $created = $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Guest HR',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
        ], $headers)->assertCreated();

        $bookingId = (int) $created->json('data.booking.id');

        // Cancel releases slot
        $this->deleteJson("/api/booking/{$bookingId}", ['date' => $activeDate], $headers)
            ->assertOk()
            ->assertJsonPath('success', true);

        // Slot 14:00 can be booked again after cancel
        $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Guest HR Rebook',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
        ], $headers)->assertCreated();

        // Reset Demo clears custom bookings and restores initial schedule
        $resetRes = $this->postJson('/api/booking/reset', [], $headers)
            ->assertOk()
            ->assertJsonPath('meta.action', 'RESET-DEMO');

        $andiSlots = $resetRes->json('data.state.barbers.0.slots');
        $slot14 = collect($andiSlots)->firstWhere('time_slot', '14:00');
        $this->assertSame('available', $slot14['status']);
    }
}
