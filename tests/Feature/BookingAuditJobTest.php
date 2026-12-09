<?php

namespace Tests\Feature;

use App\Jobs\RecordBookingAuditJob;
use App\Models\Barber;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BookingAuditJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_booking_dispatches_audit_job_with_retry_policy_and_conflict_does_not(): void
    {
        Queue::fake();

        $headers = ['X-Sandbox-Token' => 'SBX-AUDIT-JOB'];
        $stateRes = $this->getJson('/api/booking/state', $headers)->assertOk();
        $activeDate = (string) $stateRes->json('data.state.active_date');

        $andi = Barber::where('sandbox_token', 'SBX-AUDIT-JOB')
            ->where('chair_code', 'CHAIR 01')
            ->firstOrFail();
        $service = Service::where('sandbox_token', 'SBX-AUDIT-JOB')->firstOrFail();

        $created = $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Audit Customer',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
            'request_tag' => 'AUDIT-1',
        ], $headers)->assertCreated();

        $bookingCode = (string) $created->json('data.booking.booking_code');

        // Duplicate attempt must return 409 and NOT dispatch another audit job
        $this->postJson('/api/booking/store', [
            'barber_id' => $andi->id,
            'service_id' => $service->id,
            'customer_name' => 'Conflict Customer',
            'booking_date' => $activeDate,
            'time_slot' => '14:00',
            'request_tag' => 'AUDIT-2',
        ], $headers)->assertStatus(409);

        Queue::assertPushed(RecordBookingAuditJob::class, 1);
        Queue::assertPushed(RecordBookingAuditJob::class, function (RecordBookingAuditJob $job) use ($bookingCode, $andi, $activeDate): bool {
            return $job->tries === 3
                && $job->backoff === [5, 15]
                && $job->bookingCode === $bookingCode
                && $job->barberId === $andi->id
                && $job->bookingDate === $activeDate
                && $job->timeSlot === '14:00'
                && $job->customerName === 'Audit Customer'
                && $job->afterCommit === true;
        });
    }

    public function test_audit_job_writes_structured_json_line_to_booking_json_channel(): void
    {
        $logPath = storage_path('logs/booking-audit-test-'.uniqid('', true).'.log');
        config(['logging.channels.booking_json.handler_with.stream' => $logPath]);
        Log::forgetChannel('booking_json');

        try {
            $job = new RecordBookingAuditJob(
                bookingId: 99,
                bookingCode: 'BRB-JSON',
                sandboxToken: 'SBX-JSON',
                barberId: 1,
                barberName: 'Andi Pratama',
                serviceId: 1,
                serviceName: 'Heritage Cut & Wash',
                customerName: 'Guest HR',
                bookingDate: '2026-12-10',
                timeSlot: '14:00',
                status: 'confirmed',
                requestTag: 'REQ-1',
                durationMs: 12.5,
                recordedAt: '2026-12-10T07:00:00+00:00',
            );

            $job->handle();

            $this->assertFileExists($logPath);
            $lines = array_values(array_filter(file($logPath, FILE_IGNORE_NEW_LINES) ?: []));
            $this->assertNotEmpty($lines);

            $decoded = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('booking.confirmed', $decoded['message']);
            $this->assertSame('BRB-JSON', $decoded['context']['booking_code']);
            $this->assertSame('14:00', $decoded['context']['time_slot']);
            $this->assertSame('Guest HR', $decoded['context']['customer_name']);
        } finally {
            Log::forgetChannel('booking_json');
            if (file_exists($logPath)) {
                @unlink($logPath);
            }
        }
    }
}
