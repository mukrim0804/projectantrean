<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiDocsController extends Controller
{
    /**
     * Render interactive Scalar API documentation UI backed by /docs/openapi.json.
     */
    public function ui(): View
    {
        return view('docs.api', [
            'specUrl' => route('docs.openapi'),
        ]);
    }

    /**
     * Serve zero-dependency OpenAPI 3.1.0 specification JSON for all live endpoints.
     */
    public function spec(Request $request): JsonResponse
    {
        $slots = (array) config('booking.operational_slots', ['10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00']);

        $spec = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Karta & Co. Barbershop — Queue & Booking API',
                'version' => '1.0.0',
                'description' => 'Zero-Auth sandboxed appointment booking API enforcing concurrency-safe anti-double-booking via a database Composite Unique Index (`bookings_barber_date_slot_unique`), returning deterministic HTTP 409 Conflict payloads and dispatching asynchronous structured JSON audit jobs.',
            ],
            'servers' => [
                [
                    'url' => $request->getSchemeAndHttpHost(),
                    'description' => 'Current environment',
                ],
            ],
            'tags' => [
                ['name' => 'Booking', 'description' => 'Schedule inspection, atomic slot reservation, cancellation, and sandbox reset'],
                ['name' => 'System', 'description' => 'Liveness and dependency health checks'],
            ],
            'paths' => [
                '/api/health' => [
                    'get' => [
                        'tags' => ['System'],
                        'summary' => 'Service & dependency health check',
                        'description' => 'Checks database connectivity and latency, plus Redis connectivity when CACHE_STORE or QUEUE_CONNECTION uses redis (reports status="skipped" on cPanel/sync/file stacks).',
                        'responses' => [
                            '200' => [
                                'description' => 'Service is healthy',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/HealthResponse'],
                                    ],
                                ],
                            ],
                            '503' => [
                                'description' => 'Database or active Redis check failed',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/HealthResponse'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '/api/booking/state' => [
                    'get' => [
                        'tags' => ['Booking'],
                        'summary' => 'Fetch schedule matrix and sandbox state',
                        'description' => 'Auto-seeds an isolated guest sandbox on first request and returns all barbers, services, slots, occupancy metrics, and operational dates.',
                        'parameters' => [
                            [
                                'name' => 'date',
                                'in' => 'query',
                                'required' => false,
                                'description' => 'Requested operational date (YYYY-MM-DD, within Today..Today+2).',
                                'schema' => ['type' => 'string', 'format' => 'date', 'example' => '2026-12-10'],
                            ],
                            [
                                'name' => 'X-Sandbox-Token',
                                'in' => 'header',
                                'required' => false,
                                'description' => 'Optional sandbox isolation token (honored outside production or when BOOKING_ALLOW_HEADER_TOKEN=true).',
                                'schema' => ['type' => 'string', 'maxLength' => 32, 'example' => 'SBX-DEMO01'],
                            ],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Schedule state payload',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/BookingStateResponse'],
                                    ],
                                ],
                            ],
                            '429' => [
                                'description' => 'Rate limit exceeded',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/RateLimitResponse'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '/api/booking/store' => [
                    'post' => [
                        'tags' => ['Booking'],
                        'summary' => 'Create a slot booking (anti-double-booking guarded)',
                        'description' => 'Executes an INSERT-first transaction guarded by the database Composite Unique Index `(barber_id, booking_date, time_slot)`. Dispatches `RecordBookingAuditJob` after commit on HTTP 201, or returns HTTP 409 Conflict with SQLSTATE details on unique violation.',
                        'parameters' => [
                            [
                                'name' => 'X-Sandbox-Token',
                                'in' => 'header',
                                'required' => false,
                                'schema' => ['type' => 'string', 'maxLength' => 32],
                            ],
                        ],
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/StoreBookingRequest'],
                                ],
                            ],
                        ],
                        'responses' => [
                            '201' => [
                                'description' => 'Booking confirmed and slot locked',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/BookingCreatedResponse'],
                                    ],
                                ],
                            ],
                            '409' => [
                                'description' => 'Double-booking conflict rejected by DB Composite Unique Index',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/BookingConflictResponse'],
                                    ],
                                ],
                            ],
                            '422' => [
                                'description' => 'Validation error, past time slot, or cross-sandbox entity mismatch',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/ValidationErrorResponse'],
                                    ],
                                ],
                            ],
                            '429' => [
                                'description' => 'Rate limit or per-sandbox booking quota exceeded',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/RateLimitResponse'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '/api/booking/{booking}' => [
                    'delete' => [
                        'tags' => ['Booking'],
                        'summary' => 'Cancel an active booking and release the slot lock',
                        'parameters' => [
                            [
                                'name' => 'booking',
                                'in' => 'path',
                                'required' => true,
                                'description' => 'Numeric booking ID belonging to the active sandbox',
                                'schema' => ['type' => 'integer', 'minimum' => 1],
                            ],
                            [
                                'name' => 'X-Sandbox-Token',
                                'in' => 'header',
                                'required' => false,
                                'schema' => ['type' => 'string', 'maxLength' => 32],
                            ],
                        ],
                        'requestBody' => [
                            'required' => false,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'date' => ['type' => 'string', 'format' => 'date'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Booking cancelled and slot released',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/BookingCancelledResponse'],
                                    ],
                                ],
                            ],
                            '404' => [
                                'description' => 'Booking not found in active sandbox',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/BookingCancelledResponse'],
                                    ],
                                ],
                            ],
                            '429' => [
                                'description' => 'Rate limit exceeded',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/RateLimitResponse'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '/api/booking/reset' => [
                    'post' => [
                        'tags' => ['Booking'],
                        'summary' => 'Reset active sandbox back to initial seeded schedule',
                        'parameters' => [
                            [
                                'name' => 'X-Sandbox-Token',
                                'in' => 'header',
                                'required' => false,
                                'schema' => ['type' => 'string', 'maxLength' => 32],
                            ],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Sandbox reset successfully',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/ResetDemoResponse'],
                                    ],
                                ],
                            ],
                            '429' => [
                                'description' => 'Reset cooldown or rate limit active',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => '#/components/schemas/RateLimitResponse'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'components' => [
                'schemas' => [
                    'HealthResponse' => [
                        'type' => 'object',
                        'required' => ['status', 'timestamp', 'checks'],
                        'properties' => [
                            'status' => ['type' => 'string', 'enum' => ['ok', 'error']],
                            'timestamp' => ['type' => 'string', 'format' => 'date-time'],
                            'checks' => [
                                'type' => 'object',
                                'properties' => [
                                    'database' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'ok' => ['type' => 'boolean'],
                                            'driver' => ['type' => 'string'],
                                            'latency_ms' => ['type' => 'number'],
                                            'error' => ['type' => 'string'],
                                        ],
                                    ],
                                    'redis' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'ok' => ['type' => 'boolean'],
                                            'status' => ['type' => 'string', 'enum' => ['ok', 'skipped', 'error']],
                                            'latency_ms' => ['type' => 'number'],
                                            'error' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'TraceStep' => [
                        'type' => 'object',
                        'properties' => [
                            'step' => ['type' => 'string'],
                            'status' => ['type' => 'string', 'enum' => ['ok', 'info', 'error']],
                            'detail' => ['type' => 'string'],
                        ],
                    ],
                    'StoreBookingRequest' => [
                        'type' => 'object',
                        'required' => ['barber_id', 'service_id', 'customer_name', 'booking_date', 'time_slot'],
                        'properties' => [
                            'barber_id' => ['type' => 'integer', 'minimum' => 1, 'example' => 1],
                            'service_id' => ['type' => 'integer', 'minimum' => 1, 'example' => 1],
                            'customer_name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 60, 'example' => 'Guest HR'],
                            'booking_date' => ['type' => 'string', 'format' => 'date', 'example' => '2026-12-10'],
                            'time_slot' => ['type' => 'string', 'enum' => array_values($slots), 'example' => '14:00'],
                            'request_tag' => ['type' => ['string', 'null'], 'maxLength' => 24, 'example' => 'REQ-1'],
                        ],
                    ],
                    'BookingStateResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => true],
                            'http_status' => ['type' => 'integer', 'example' => 200],
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'state' => ['type' => 'object'],
                                ],
                            ],
                            'meta' => [
                                'type' => 'object',
                                'properties' => [
                                    'action' => ['type' => 'string'],
                                    'http_status' => ['type' => 'integer'],
                                    'duration_ms' => ['type' => 'number'],
                                    'trace' => [
                                        'type' => 'array',
                                        'items' => ['$ref' => '#/components/schemas/TraceStep'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'BookingCreatedResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => true],
                            'http_status' => ['type' => 'integer', 'example' => 201],
                            'status_label' => ['type' => 'string'],
                            'constraint_name' => ['type' => 'string', 'example' => 'bookings_barber_date_slot_unique'],
                            'message' => ['type' => 'string'],
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'booking' => ['type' => 'object'],
                                    'state' => ['type' => 'object'],
                                ],
                            ],
                            'meta' => ['type' => 'object'],
                        ],
                    ],
                    'BookingConflictResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => false],
                            'http_status' => ['type' => 'integer', 'example' => 409],
                            'status_label' => ['type' => 'string'],
                            'error_code' => ['type' => 'string', 'example' => 'SLOT_ALREADY_BOOKED'],
                            'conflict_source' => ['type' => 'string', 'example' => 'DB_COMPOSITE_UNIQUE_INDEX'],
                            'constraint_name' => ['type' => 'string', 'example' => 'bookings_barber_date_slot_unique'],
                            'sqlstate' => ['type' => 'string', 'example' => '23505'],
                            'message' => ['type' => 'string'],
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'existing_booking' => ['type' => ['object', 'null']],
                                    'state' => ['type' => 'object'],
                                ],
                            ],
                            'meta' => ['type' => 'object'],
                        ],
                    ],
                    'ValidationErrorResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => false],
                            'http_status' => ['type' => 'integer', 'example' => 422],
                            'error_code' => ['type' => ['string', 'null'], 'example' => 'PAST_TIME_SLOT'],
                            'message' => ['type' => 'string'],
                            'errors' => ['type' => 'object'],
                        ],
                    ],
                    'RateLimitResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => false],
                            'http_status' => ['type' => 'integer', 'example' => 429],
                            'status_label' => ['type' => 'string', 'example' => 'TOO MANY REQUESTS'],
                            'message' => ['type' => 'string'],
                            'retry_after' => ['type' => 'integer'],
                            'meta' => ['type' => 'object'],
                        ],
                    ],
                    'BookingCancelledResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean'],
                            'http_status' => ['type' => 'integer', 'example' => 200],
                            'status_label' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                            'data' => ['type' => 'object'],
                            'meta' => ['type' => 'object'],
                        ],
                    ],
                    'ResetDemoResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => true],
                            'http_status' => ['type' => 'integer', 'example' => 200],
                            'status_label' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                            'data' => ['type' => 'object'],
                            'meta' => ['type' => 'object'],
                        ],
                    ],
                ],
            ],
        ];

        return response()->json($spec, 200, [
            'Content-Type' => 'application/json',
        ]);
    }
}
