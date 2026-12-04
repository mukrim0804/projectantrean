<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $rateLimitResponse = static function (string $actionLabel, string $messageKey): \Closure {
            return static function (Request $request, array $headers) use ($actionLabel, $messageKey): Response {
                $retryAfter = (int) ($headers['Retry-After'] ?? 15);

                return response()->json([
                    'success' => false,
                    'http_status' => 429,
                    'status_label' => 'TOO MANY REQUESTS',
                    'message' => __('booking.rate_limit.retry_suffix', [
                        'message' => __($messageKey),
                        'seconds' => $retryAfter,
                    ]),
                    'retry_after' => $retryAfter,
                    'meta' => [
                        'action' => 'RATE-LIMITED',
                        'http_status' => 429,
                        'duration_ms' => 0.1,
                        'trace' => [
                            [
                                'step' => 'ANTI-SPAM GUARD (HTTP 429)',
                                'status' => 'error',
                                'detail' => __('booking.rate_limit.trace_detail', [
                                    'action' => $actionLabel,
                                    'ip' => $request->ip(),
                                    'seconds' => $retryAfter,
                                ]),
                            ],
                        ],
                    ],
                ], 429, $headers);
            };
        };

        RateLimiter::for('booking-create', function (Request $request) use ($rateLimitResponse): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute((int) config('booking.rate_limits.create_per_minute', 30))
                    ->by("booking:create:min:{$ip}")
                    ->response($rateLimitResponse('BOOKING', 'booking.rate_limit.booking_min')),
                Limit::perHour((int) config('booking.rate_limits.create_per_hour', 150))
                    ->by("booking:create:hour:{$ip}")
                    ->response($rateLimitResponse('BOOKING', 'booking.rate_limit.booking_hour')),
            ];
        });

        RateLimiter::for('booking-cancel', function (Request $request) use ($rateLimitResponse): Limit {
            return Limit::perMinute((int) config('booking.rate_limits.cancel_per_minute', 20))
                ->by('booking:cancel:'.(string) $request->ip())
                ->response($rateLimitResponse('CANCEL', 'booking.rate_limit.cancel_min'));
        });

        RateLimiter::for('booking-reset', function (Request $request) use ($rateLimitResponse): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute((int) config('booking.rate_limits.reset_per_minute', 5))
                    ->by("booking:reset:min:{$ip}")
                    ->response($rateLimitResponse('RESET DEMO', 'booking.rate_limit.reset_min')),
                Limit::perHour((int) config('booking.rate_limits.reset_per_hour', 25))
                    ->by("booking:reset:hour:{$ip}")
                    ->response($rateLimitResponse('RESET DEMO', 'booking.rate_limit.reset_hour')),
            ];
        });

        RateLimiter::for('booking-state', function (Request $request) use ($rateLimitResponse): Limit {
            return Limit::perMinute((int) config('booking.rate_limits.state_per_minute', 60))
                ->by('booking:state:'.(string) $request->ip())
                ->response($rateLimitResponse('READ STATE', 'booking.rate_limit.state_min'));
        });

        RateLimiter::for('booking-api-write', function (Request $request) use ($rateLimitResponse): Limit {
            return Limit::perMinute((int) config('booking.rate_limits.api_write_per_minute', 20))
                ->by('booking:api-write:'.(string) $request->ip())
                ->response($rateLimitResponse('API WRITE', 'booking.rate_limit.api_write_min'));
        });
    }
}
