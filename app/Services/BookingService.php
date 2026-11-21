<?php

namespace App\Services;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingService
{
    public function __construct(
        private readonly BookingSandboxService $sandboxService,
    ) {}

    /**
     * Create a booking using INSERT-first under DB transaction so the database
     * Composite Unique Index (barber_id, booking_date, time_slot) enforces concurrency safety.
     *
     * @return array<string, mixed>
     */
    public function createBooking(
        string $sandboxToken,
        int $barberId,
        int $serviceId,
        string $customerName,
        string $bookingDate,
        string $timeSlot,
        ?string $requestTag = null,
    ): array {
        $startedAt = microtime(true);
        $tagPrefix = $requestTag ? "[{$requestTag}] " : '';
        $trace = [];

        // 1. Validate Barber & Service belong to active sandbox (prevents cross-sandbox IDOR)
        $barber = Barber::where('sandbox_token', $sandboxToken)->where('id', $barberId)->first();
        $service = Service::where('sandbox_token', $sandboxToken)->where('id', $serviceId)->first();

        if (! $barber || ! $service) {
            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

            return [
                'success' => false,
                'http_status' => 422,
                'status_label' => 'UNPROCESSABLE ENTITY',
                'error_code' => 'INVALID_SANDBOX_ENTITY',
                'message' => 'Kapster atau layanan tidak ditemukan pada sesi sandbox aktif.',
                'duration_ms' => $durationMs,
                'trace' => [
                    [
                        'step' => "{$tagPrefix}ENTITY OWNERSHIP GUARD (422)",
                        'status' => 'error',
                        'detail' => "barber_id={$barberId} / service_id={$serviceId} tidak cocok dengan {$sandboxToken}",
                    ],
                ],
            ];
        }

        // 2. Validate Operational Time Slot & Reject Past Date/Time on Server
        $tz = $this->sandboxService->timezone();
        $now = $this->sandboxService->nowOperational();
        $slotDateTime = Carbon::createFromFormat('Y-m-d H:i', "{$bookingDate} {$timeSlot}", $tz);

        if ($slotDateTime === false || $slotDateTime->lessThanOrEqualTo($now)) {
            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);
            $tzLabel = (string) config('booking.timezone_label', 'WIB');

            return [
                'success' => false,
                'http_status' => 422,
                'status_label' => 'SLOT TERLEWAT (422)',
                'error_code' => 'PAST_TIME_SLOT',
                'message' => "Slot {$bookingDate} pukul {$timeSlot} {$tzLabel} sudah lewat dari waktu operasional saat ini ({$now->format('Y-m-d H:i')} {$tzLabel}).",
                'duration_ms' => $durationMs,
                'trace' => [
                    [
                        'step' => "{$tagPrefix}PAST-TIME SERVER GUARD (HTTP 422)",
                        'status' => 'error',
                        'detail' => "Ditolak server: {$bookingDate} {$timeSlot} <= waktu sekarang {$now->format('Y-m-d H:i')} {$tzLabel}",
                    ],
                ],
            ];
        }

        $trace[] = [
            'step' => "{$tagPrefix}TIME & ENTITY VALIDATED",
            'status' => 'ok',
            'detail' => "{$barber->chair_code} ({$barber->name}) · {$bookingDate} {$timeSlot} · {$service->name}",
        ];

        $bookingCode = 'BRB-'.strtoupper(Str::random(4));

        // 3. Execute atomic INSERT directly — rely on DB Composite Unique Index to resolve race conditions
        try {
            $booking = DB::transaction(function () use (
                $sandboxToken,
                $bookingCode,
                $barber,
                $service,
                $customerName,
                $bookingDate,
                $timeSlot,
            ): Booking {
                return Booking::create([
                    'sandbox_token' => $sandboxToken,
                    'booking_code' => $bookingCode,
                    'barber_id' => $barber->id,
                    'service_id' => $service->id,
                    'customer_name' => $customerName,
                    'booking_date' => $bookingDate,
                    'time_slot' => $timeSlot,
                    'status' => Booking::STATUS_CONFIRMED,
                ]);
            });

            $booking->load(['barber', 'service']);
            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

            $trace[] = [
                'step' => "{$tagPrefix}INSERT + UNIQUE INDEX PASS",
                'status' => 'ok',
                'detail' => "bookings_barber_date_slot_unique ({$barber->id}, {$bookingDate}, {$timeSlot}) terkunci atomik",
            ];
            $trace[] = [
                'step' => "{$tagPrefix}COMMIT -> HTTP 201 CREATED",
                'status' => 'ok',
                'detail' => "Kode {$booking->booking_code} atas nama {$booking->customer_name} ({$durationMs} ms)",
            ];

            return [
                'success' => true,
                'http_status' => 201,
                'status_label' => 'CREATED · JADWAL TERKUNCI',
                'message' => "Booking berhasil dikunci untuk {$barber->name} pada {$bookingDate} jam {$timeSlot}.",
                'constraint_name' => 'bookings_barber_date_slot_unique',
                'request_tag' => $requestTag,
                'duration_ms' => $durationMs,
                'booking' => [
                    'id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'barber_id' => $booking->barber_id,
                    'barber_name' => $barber->name,
                    'chair_code' => $barber->chair_code,
                    'service_id' => $booking->service_id,
                    'service_name' => $service->name,
                    'duration_mins' => $service->duration_mins,
                    'price' => $service->price,
                    'customer_name' => $booking->customer_name,
                    'booking_date' => $bookingDate,
                    'time_slot' => $timeSlot,
                    'status' => $booking->status,
                ],
                'trace' => $trace,
            ];
        } catch (UniqueConstraintViolationException $e) {
            return $this->buildConflictResponse(
                $barber,
                $bookingDate,
                $timeSlot,
                $customerName,
                $requestTag,
                $startedAt,
                $trace,
                $e,
            );
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return $this->buildConflictResponse(
                    $barber,
                    $bookingDate,
                    $timeSlot,
                    $customerName,
                    $requestTag,
                    $startedAt,
                    $trace,
                    $e,
                );
            }

            throw $e;
        }
    }

    /**
     * Cancel an active booking in the current sandbox (releases the unique slot lock).
     *
     * @return array<string, mixed>
     */
    public function cancelBooking(string $sandboxToken, int $bookingId): array
    {
        $startedAt = microtime(true);

        $booking = Booking::with('barber')
            ->where('sandbox_token', $sandboxToken)
            ->where('id', $bookingId)
            ->first();

        if (! $booking) {
            return [
                'success' => false,
                'http_status' => 404,
                'status_label' => 'NOT FOUND',
                'message' => 'Data reservasi tidak ditemukan pada sesi sandbox ini.',
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'trace' => [
                    [
                        'step' => 'CANCEL GUARD (HTTP 404)',
                        'status' => 'error',
                        'detail' => "Booking #{$bookingId} tidak ditemukan pada {$sandboxToken}",
                    ],
                ],
            ];
        }

        $barberName = $booking->barber?->name ?? 'Kapster';
        $bookingDate = (string) $booking->booking_date;
        $timeSlot = $booking->time_slot;
        $code = $booking->booking_code;

        DB::transaction(function () use ($booking): void {
            // Release composite unique tuple (barber_id, booking_date, time_slot) cleanly
            $booking->delete();
        });

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        return [
            'success' => true,
            'http_status' => 200,
            'status_label' => 'CANCELLED · SLOT DIBUKA',
            'message' => "Reservasi {$code} ({$barberName} · {$timeSlot}) dibatalkan. Slot kembali tersedia.",
            'duration_ms' => $durationMs,
            'trace' => [
                [
                    'step' => 'RELEASE UNIQUE SLOT LOCK (HTTP 200)',
                    'status' => 'info',
                    'detail' => "{$code} dibatalkan ({$barberName}, {$bookingDate} {$timeSlot}) — tuple indeks unik dilepas ({$durationMs} ms)",
                ],
            ],
        ];
    }

    /**
     * Detect SQLSTATE unique constraint violation across SQLite, MySQL/MariaDB, and PostgreSQL.
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        if (in_array($sqlState, ['23000', '23505'], true)) {
            if ($driverCode === 0 || in_array($driverCode, [19, 1062, 1555, 2067], true)) {
                return true;
            }
        }

        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'unique constraint')
            || str_contains($msg, 'duplicate entry')
            || str_contains($msg, 'bookings_barber_date_slot_unique');
    }

    /**
     * Build structured HTTP 409 Conflict payload when DB Composite Unique Index rejects a duplicate insert.
     *
     * @param  array<int, array<string, mixed>>  $trace
     * @return array<string, mixed>
     */
    private function buildConflictResponse(
        Barber $barber,
        string $bookingDate,
        string $timeSlot,
        string $attemptedCustomer,
        ?string $requestTag,
        float $startedAt,
        array $trace,
        QueryException $exception,
    ): array {
        $existing = Booking::with('service')
            ->where('barber_id', $barber->id)
            ->where('booking_date', $bookingDate)
            ->where('time_slot', $timeSlot)
            ->first();

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);
        $tagPrefix = $requestTag ? "[{$requestTag}] " : '';
        $sqlState = (string) ($exception->errorInfo[0] ?? '23000');
        $ownerName = $existing?->customer_name ?? 'Pelanggan lain';
        $ownerCode = $existing?->booking_code ?? '-';

        $trace[] = [
            'step' => "{$tagPrefix}DB UNIQUE INDEX REJECT (SQLSTATE {$sqlState})",
            'status' => 'error',
            'detail' => "bookings_barber_date_slot_unique menolak tuple ({$barber->id}, {$bookingDate}, {$timeSlot})",
        ];
        $trace[] = [
            'step' => "{$tagPrefix}ROLLBACK -> HTTP 409 CONFLICT",
            'status' => 'error',
            'detail' => "Slot sudah dimiliki {$ownerName} ({$ownerCode}). Permintaan '{$attemptedCustomer}' ditolak ({$durationMs} ms)",
        ];

        return [
            'success' => false,
            'http_status' => 409,
            'status_label' => 'CONFLICT · SLOT SUDAH TERISI',
            'error_code' => 'SLOT_ALREADY_BOOKED',
            'conflict_source' => 'DB_COMPOSITE_UNIQUE_INDEX',
            'constraint_name' => 'bookings_barber_date_slot_unique',
            'sqlstate' => $sqlState,
            'request_tag' => $requestTag,
            'message' => "Bentrok jadwal ditolak database! Slot {$barber->name} pada {$bookingDate} jam {$timeSlot} sudah terisi oleh {$ownerName} ({$ownerCode}).",
            'duration_ms' => $durationMs,
            'existing_booking' => $existing ? [
                'booking_code' => $existing->booking_code,
                'customer_name' => $existing->customer_name,
                'service_name' => $existing->service?->name ?? '-',
                'booking_date' => $bookingDate,
                'time_slot' => $timeSlot,
                'barber_name' => $barber->name,
                'chair_code' => $barber->chair_code,
            ] : null,
            'trace' => $trace,
        ];
    }
}
