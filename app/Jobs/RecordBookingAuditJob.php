<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class RecordBookingAuditJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [5, 15];

    public function __construct(
        public readonly int $bookingId,
        public readonly string $bookingCode,
        public readonly string $sandboxToken,
        public readonly int $barberId,
        public readonly string $barberName,
        public readonly int $serviceId,
        public readonly string $serviceName,
        public readonly string $customerName,
        public readonly string $bookingDate,
        public readonly string $timeSlot,
        public readonly string $status,
        public readonly ?string $requestTag,
        public readonly float $durationMs,
        public readonly string $recordedAt,
    ) {}

    public function handle(): void
    {
        Log::channel('booking_json')->info('booking.confirmed', [
            'event' => 'booking.confirmed',
            'booking_id' => $this->bookingId,
            'booking_code' => $this->bookingCode,
            'sandbox_token' => $this->sandboxToken,
            'barber_id' => $this->barberId,
            'barber_name' => $this->barberName,
            'service_id' => $this->serviceId,
            'service_name' => $this->serviceName,
            'customer_name' => $this->customerName,
            'booking_date' => $this->bookingDate,
            'time_slot' => $this->timeSlot,
            'status' => $this->status,
            'request_tag' => $this->requestTag,
            'duration_ms' => $this->durationMs,
            'queue_connection' => (string) config('queue.default'),
            'db_driver' => (string) config('database.default'),
            'recorded_at' => $this->recordedAt,
        ]);
    }
}
