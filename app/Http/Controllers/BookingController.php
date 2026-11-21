<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookingRequest;
use App\Services\BookingSandboxService;
use App\Services\BookingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingSandboxService $sandboxService,
        private readonly BookingService $bookingService,
    ) {}

    /**
     * Render the Zero-Auth Barbershop Booking Ledger page.
     */
    public function index(Request $request): View
    {
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $seedMeta = $this->sandboxService->ensureSeeded($sandboxToken);
        $state = $this->sandboxService->getStatePayload($sandboxToken, $request->query('date'));

        return view('booking.index', [
            'initialState' => $state,
            'initialSeedMeta' => $seedMeta,
            'endpoints' => [
                'state' => route('booking.state', [], false),
                'store' => route('booking.store', [], false),
                'cancelBase' => '/booking',
                'reset' => route('booking.reset', [], false),
            ],
        ]);
    }

    /**
     * Return live JSON schedule state for active sandbox & requested date.
     */
    public function state(Request $request): JsonResponse
    {
        $startedAt = microtime(true);
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $seedMeta = $this->sandboxService->ensureSeeded($sandboxToken);
        $requestedDate = is_string($request->query('date')) ? $request->query('date') : null;
        $state = $this->sandboxService->getStatePayload($sandboxToken, $requestedDate);

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        return response()->json([
            'success' => true,
            'http_status' => 200,
            'data' => [
                'state' => $state,
            ],
            'meta' => [
                'action' => $seedMeta['seeded'] ? 'AUTO-SEED' : 'SYNC-STATE',
                'http_status' => 200,
                'duration_ms' => $durationMs,
                'trace' => $seedMeta['seeded']
                    ? $seedMeta['trace']
                    : [
                        [
                            'step' => 'SCHEDULE SYNC (HTTP 200)',
                            'status' => 'info',
                            'detail' => "Jadwal tanggal {$state['active_date']} disinkronkan ({$state['summary']['booked_slots']}/{$state['summary']['total_slots']} slot terisi)",
                        ],
                    ],
            ],
        ]);
    }

    /**
     * Persist a booking guarded by DB Composite Unique Index (barber_id, booking_date, time_slot).
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $this->sandboxService->ensureSeeded($sandboxToken);

        if ($this->sandboxService->isBookingQuotaExceeded($sandboxToken)) {
            $maxRows = (int) config('booking.max_bookings_per_sandbox', 40);

            return response()->json([
                'success' => false,
                'http_status' => 429,
                'status_label' => 'SANDBOX QUOTA GUARD',
                'message' => "Batas maksimal {$maxRows} reservasi pada sesi sandbox ini tercapai. Klik Reset Demo untuk sesi bersih.",
                'meta' => [
                    'action' => 'QUOTA-GUARD',
                    'http_status' => 429,
                    'duration_ms' => 0.2,
                    'trace' => [
                        [
                            'step' => 'SANDBOX QUOTA GUARD (HTTP 429)',
                            'status' => 'error',
                            'detail' => "Sesi {$sandboxToken} mencapai batas {$maxRows} baris bookings — klik Reset Demo",
                        ],
                    ],
                ],
            ], 429);
        }

        $validated = $request->validated();

        $result = $this->bookingService->createBooking(
            sandboxToken: $sandboxToken,
            barberId: (int) $validated['barber_id'],
            serviceId: (int) $validated['service_id'],
            customerName: trim((string) $validated['customer_name']),
            bookingDate: (string) $validated['booking_date'],
            timeSlot: (string) $validated['time_slot'],
            requestTag: isset($validated['request_tag']) ? trim((string) $validated['request_tag']) : null,
        );

        $activeDate = (string) $validated['booking_date'];
        $state = $this->sandboxService->getStatePayload($sandboxToken, $activeDate);

        $httpStatus = (int) $result['http_status'];
        $action = match ($httpStatus) {
            201 => 'BOOKING-201',
            409 => 'CONFLICT-409',
            default => 'REJECTED-422',
        };

        return response()->json([
            'success' => (bool) $result['success'],
            'http_status' => $httpStatus,
            'status_label' => $result['status_label'],
            'error_code' => $result['error_code'] ?? null,
            'conflict_source' => $result['conflict_source'] ?? null,
            'constraint_name' => $result['constraint_name'] ?? null,
            'sqlstate' => $result['sqlstate'] ?? null,
            'request_tag' => $result['request_tag'] ?? null,
            'message' => $result['message'],
            'data' => [
                'booking' => $result['booking'] ?? null,
                'existing_booking' => $result['existing_booking'] ?? null,
                'state' => $state,
            ],
            'meta' => [
                'action' => $action,
                'http_status' => $httpStatus,
                'duration_ms' => $result['duration_ms'],
                'trace' => $result['trace'],
            ],
        ], $httpStatus);
    }

    /**
     * Cancel an existing booking inside active sandbox so HR can re-test slots if desired.
     */
    public function cancel(Request $request, int $booking): JsonResponse
    {
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $this->sandboxService->ensureSeeded($sandboxToken);

        $result = $this->bookingService->cancelBooking($sandboxToken, $booking);
        $requestedDate = is_string($request->input('date')) ? $request->input('date') : null;
        $state = $this->sandboxService->getStatePayload($sandboxToken, $requestedDate);

        $httpStatus = (int) $result['http_status'];

        return response()->json([
            'success' => (bool) $result['success'],
            'http_status' => $httpStatus,
            'status_label' => $result['status_label'],
            'message' => $result['message'],
            'data' => [
                'state' => $state,
            ],
            'meta' => [
                'action' => $result['success'] ? 'CANCEL-200' : 'NOT-FOUND-404',
                'http_status' => $httpStatus,
                'duration_ms' => $result['duration_ms'],
                'trace' => $result['trace'],
            ],
        ], $httpStatus);
    }

    /**
     * Reset active sandbox back to initial pre-seeded barbers, services, and appointments.
     */
    public function reset(Request $request): JsonResponse
    {
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);

        $remainingCooldown = $this->sandboxService->checkResetCooldown($sandboxToken);
        if ($remainingCooldown !== null) {
            return response()->json([
                'success' => false,
                'http_status' => 429,
                'status_label' => 'RESET COOLDOWN (429)',
                'message' => "Cooldown anti-spam aktif. Tunggu {$remainingCooldown} detik sebelum menekan Reset Demo lagi.",
                'retry_after' => $remainingCooldown,
                'meta' => [
                    'action' => 'COOLDOWN-429',
                    'http_status' => 429,
                    'duration_ms' => 0.1,
                    'trace' => [
                        [
                            'step' => 'RESET COOLDOWN GUARD (HTTP 429)',
                            'status' => 'error',
                            'detail' => "Reset berulang terlalu cepat pada {$sandboxToken} — tunggu {$remainingCooldown} detik",
                        ],
                    ],
                ],
            ], 429, ['Retry-After' => (string) $remainingCooldown]);
        }

        $resetMeta = $this->sandboxService->resetSandbox($sandboxToken);
        $state = $this->sandboxService->getStatePayload($sandboxToken);

        return response()->json([
            'success' => true,
            'http_status' => 200,
            'status_label' => 'RESET DEMO BERHASIL',
            'message' => 'Seluruh jadwal kursi kapster & layanan berhasil dikembalikan ke data awal (Andi 14:00 tersedia).',
            'data' => [
                'state' => $state,
            ],
            'meta' => [
                'action' => 'RESET-DEMO',
                'http_status' => 200,
                'duration_ms' => $resetMeta['duration_ms'],
                'trace' => $resetMeta['trace'],
            ],
        ]);
    }
}
