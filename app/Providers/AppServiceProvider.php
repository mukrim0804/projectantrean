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
        $rateLimitResponse = static function (string $actionLabel, string $message): \Closure {
            return static function (Request $request, array $headers) use ($actionLabel, $message): Response {
                $retryAfter = (int) ($headers['Retry-After'] ?? 15);

                return response()->json([
                    'success' => false,
                    'http_status' => 429,
                    'status_label' => 'TOO MANY REQUESTS',
                    'message' => "{$message} Coba lagi dalam {$retryAfter} detik.",
                    'retry_after' => $retryAfter,
                    'meta' => [
                        'action' => 'RATE-LIMITED',
                        'http_status' => 429,
                        'duration_ms' => 0.1,
                        'trace' => [
                            [
                                'step' => 'ANTI-SPAM GUARD (HTTP 429)',
                                'status' => 'error',
                                'detail' => "{$actionLabel} dibatasi untuk IP {$request->ip()} — retry setelah {$retryAfter} detik",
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
                    ->response($rateLimitResponse('BOOKING', 'Terlalu banyak permintaan booking dalam 1 menit.')),
                Limit::perHour((int) config('booking.rate_limits.create_per_hour', 150))
                    ->by("booking:create:hour:{$ip}")
                    ->response($rateLimitResponse('BOOKING', 'Batas permintaan booking per jam tercapai.')),
            ];
        });

        RateLimiter::for('booking-cancel', function (Request $request) use ($rateLimitResponse): Limit {
            return Limit::perMinute((int) config('booking.rate_limits.cancel_per_minute', 20))
                ->by('booking:cancel:'.(string) $request->ip())
                ->response($rateLimitResponse('CANCEL', 'Terlalu banyak permintaan pembatalan dalam 1 menit.'));
        });

        RateLimiter::for('booking-reset', function (Request $request) use ($rateLimitResponse): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute((int) config('booking.rate_limits.reset_per_minute', 5))
                    ->by("booking:reset:min:{$ip}")
                    ->response($rateLimitResponse('RESET DEMO', 'Terlalu sering menekan Reset Demo dalam 1 menit.')),
                Limit::perHour((int) config('booking.rate_limits.reset_per_hour', 25))
                    ->by("booking:reset:hour:{$ip}")
                    ->response($rateLimitResponse('RESET DEMO', 'Batas Reset Demo per jam tercapai.')),
            ];
        });

        RateLimiter::for('booking-state', function (Request $request) use ($rateLimitResponse): Limit {
            return Limit::perMinute((int) config('booking.rate_limits.state_per_minute', 60))
                ->by('booking:state:'.(string) $request->ip())
                ->response($rateLimitResponse('READ STATE', 'Terlalu banyak permintaan sinkronisasi jadwal.'));
        });

        RateLimiter::for('booking-api-write', function (Request $request) use ($rateLimitResponse): Limit {
            return Limit::perMinute((int) config('booking.rate_limits.api_write_per_minute', 20))
                ->by('booking:api-write:'.(string) $request->ip())
                ->response($rateLimitResponse('API WRITE', 'Batas permintaan tulis API publik tercapai.'));
        });
    }
}
