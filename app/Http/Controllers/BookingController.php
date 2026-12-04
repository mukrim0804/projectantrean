<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetAppLocale;
use App\Http\Requests\StoreBookingRequest;
use App\Services\BookingSandboxService;
use App\Services\BookingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingSandboxService $sandboxService,
        private readonly BookingService $bookingService,
    ) {}

    /**
     * Switch application locale, sync cross-subdomain cookie, and redirect cleanly.
     */
    public function switchLocale(Request $request, string $locale): RedirectResponse
    {
        $locale = in_array($locale, SetAppLocale::SUPPORTED_LOCALES, true) ? $locale : 'id';

        SetAppLocale::persistLocale($request, $locale);
        App::setLocale($locale);

        $previous = url()->previous();
        $parsed = parse_url($previous);
        $target = route('booking.index');

        $previousHost = isset($parsed['host']) ? strtolower((string) $parsed['host']) : null;
        $currentHost = strtolower((string) $request->getHost());
        $isSameHost = $previousHost === null || $previousHost === $currentHost;

        if ($isSameHost && ! empty($parsed['path']) && ! str_starts_with($parsed['path'], '/lang/')) {
            $queryParams = [];
            if (! empty($parsed['query'])) {
                parse_str($parsed['query'], $queryParams);
                unset($queryParams['lang']);
            }

            $base = (! empty($parsed['scheme']) && ! empty($parsed['host']))
                ? $parsed['scheme'].'://'.$parsed['host'].(! empty($parsed['port']) ? ':'.$parsed['port'] : '')
                : '';

            $queryString = http_build_query($queryParams);
            $target = $base.$parsed['path'].($queryString !== '' ? '?'.$queryString : '');
        }

        return redirect()->to($target);
    }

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
                            'detail' => __('booking.api.schedule_synced', [
                                'date' => $state['active_date'],
                                'booked' => $state['summary']['booked_slots'],
                                'total' => $state['summary']['total_slots'],
                            ]),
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
                'message' => __('booking.api.quota_exceeded', ['max' => $maxRows]),
                'meta' => [
                    'action' => 'QUOTA-GUARD',
                    'http_status' => 429,
                    'duration_ms' => 0.2,
                    'trace' => [
                        [
                            'step' => 'SANDBOX QUOTA GUARD (HTTP 429)',
                            'status' => 'error',
                            'detail' => __('booking.api.quota_trace', [
                                'token' => $sandboxToken,
                                'max' => $maxRows,
                            ]),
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
                'message' => __('booking.api.reset_cooldown', ['seconds' => $remainingCooldown]),
                'retry_after' => $remainingCooldown,
                'meta' => [
                    'action' => 'COOLDOWN-429',
                    'http_status' => 429,
                    'duration_ms' => 0.1,
                    'trace' => [
                        [
                            'step' => 'RESET COOLDOWN GUARD (HTTP 429)',
                            'status' => 'error',
                            'detail' => __('booking.api.reset_cooldown_trace', [
                                'token' => $sandboxToken,
                                'seconds' => $remainingCooldown,
                            ]),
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
            'status_label' => __('booking.api.reset_status_label'),
            'message' => __('booking.api.reset_success'),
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
