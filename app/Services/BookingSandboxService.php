<?php

namespace App\Services;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingSandboxService
{
    public const SESSION_KEY = 'booking_sandbox_token';

    /**
     * Resolve Zero-Auth guest sandbox token safely with anti-bot flood protection.
     */
    public function resolveSandboxToken(Request $request): string
    {
        $allowHeaderToken = ! app()->isProduction() || (bool) config('booking.allow_header_token', false);
        if ($allowHeaderToken) {
            $headerToken = trim((string) $request->header('X-Sandbox-Token', ''));
            if ($headerToken !== '') {
                return preg_replace('/[^A-Za-z0-9_-]/', '', substr($headerToken, 0, 32)) ?: 'default';
            }
        }

        $ipHash = substr(hash('sha256', (string) $request->ip()), 0, 12);

        if ($request->hasSession()) {
            $token = (string) $request->session()->get(self::SESSION_KEY, '');
            if ($token !== '') {
                return $token;
            }

            // Anti-bot guard: stop cookie-less Python/cURL GET floods from minting infinite DB sandboxes.
            $maxPerIp = max(1, (int) config('booking.max_new_sandboxes_per_ip', 3));
            $windowSeconds = max(60, (int) config('booking.ip_sandbox_window_minutes', 30) * 60);
            $countKey = "booking:ip-seed-count:{$ipHash}";
            $lastTokenKey = "booking:ip-last-token:{$ipHash}";

            $issuedCount = (int) Cache::get($countKey, 0);
            $cachedLastToken = (string) Cache::get($lastTokenKey, '');

            if ($issuedCount >= $maxPerIp && $cachedLastToken !== '') {
                $request->session()->put(self::SESSION_KEY, $cachedLastToken);

                return $cachedLastToken;
            }

            $token = 'SBX-'.strtoupper(Str::random(6));
            $request->session()->put(self::SESSION_KEY, $token);

            Cache::put($countKey, $issuedCount + 1, $windowSeconds);
            Cache::put($lastTokenKey, $token, $windowSeconds);

            return $token;
        }

        return 'SBX-IP-'.strtoupper(substr($ipHash, 0, 6));
    }

    /**
     * Operational timezone helper.
     */
    public function timezone(): string
    {
        return (string) config('booking.timezone', 'Asia/Jakarta');
    }

    /**
     * Current time in barbershop operational timezone.
     */
    public function nowOperational(): Carbon
    {
        return Carbon::now($this->timezone());
    }

    /**
     * Resolve default active demo date so slot 14:00 is always bookable for the 40-second HR test 24/7.
     */
    public function resolveDefaultDemoDate(): Carbon
    {
        $now = $this->nowOperational();
        $cutoff = (string) config('booking.default_date_cutoff', '13:45');
        [$hour, $minute] = array_map('intval', explode(':', $cutoff));

        $cutoffToday = $now->copy()->setTime($hour, $minute, 0);

        return $now->greaterThanOrEqualTo($cutoffToday)
            ? $now->copy()->addDay()->startOfDay()
            : $now->copy()->startOfDay();
    }

    /**
     * Auto-seed sandbox data on first visit if empty + opportunistic stale sandbox cleanup.
     *
     * @return array{seeded: bool, trace: array<int, array<string, mixed>>, duration_ms: float}
     */
    public function ensureSeeded(string $sandboxToken): array
    {
        $startedAt = microtime(true);

        if (Barber::where('sandbox_token', $sandboxToken)->exists()) {
            return [
                'seeded' => false,
                'trace' => [],
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            ];
        }

        $this->pruneStaleSandboxes(force: false);

        return $this->seedFreshDataset($sandboxToken, 'AUTO-SEED');
    }

    /**
     * Reset only the active sandbox back to initial pre-seeded schedule.
     *
     * @return array{seeded: bool, trace: array<int, array<string, mixed>>, duration_ms: float}
     */
    public function resetSandbox(string $sandboxToken): array
    {
        return $this->seedFreshDataset($sandboxToken, 'RESET-DEMO');
    }

    /**
     * Enforce a short cooldown between consecutive Reset Demo clicks on the same sandbox.
     */
    public function checkResetCooldown(string $sandboxToken): ?int
    {
        $cooldownSeconds = (int) config('booking.reset_cooldown_seconds', 5);
        if ($cooldownSeconds <= 0) {
            return null;
        }

        $cacheKey = 'booking:reset-cooldown:'.sha1($sandboxToken);
        $expiresAt = Cache::get($cacheKey);

        if (is_int($expiresAt) && $expiresAt > time()) {
            return max(1, $expiresAt - time());
        }

        Cache::put($cacheKey, time() + $cooldownSeconds, $cooldownSeconds);

        return null;
    }

    /**
     * Prevent a single sandbox from accumulating unbounded booking rows.
     */
    public function isBookingQuotaExceeded(string $sandboxToken): bool
    {
        $maxRows = max(10, (int) config('booking.max_bookings_per_sandbox', 40));

        return Booking::where('sandbox_token', $sandboxToken)->count() >= $maxRows;
    }

    /**
     * Prune expired sandboxes (> TTL hours) and enforce a hard global cap on active sandboxes.
     */
    public function pruneStaleSandboxes(bool $force = false, ?int $ttlHours = null): int
    {
        if (! $force) {
            if (! Cache::add('booking:prune-lock', 1, 600)) {
                return 0;
            }
        }

        $effectiveTtl = max(1, $ttlHours ?? (int) config('booking.sandbox_ttl_hours', 24));
        $cutoff = now()->subHours($effectiveTtl);

        $expiredTokens = DB::table('barbers')
            ->select('sandbox_token', DB::raw('MAX(updated_at) as last_active'))
            ->where('sandbox_token', '!=', 'SBX-PUBLIC')
            ->groupBy('sandbox_token')
            ->having('last_active', '<', $cutoff)
            ->pluck('sandbox_token')
            ->all();

        $deletedCount = 0;
        if ($expiredTokens !== []) {
            $deletedCount += $this->deleteSandboxes($expiredTokens);
        }

        $maxActive = max(5, (int) config('booking.max_active_sandboxes', 60));
        $activeTokens = DB::table('barbers')
            ->select('sandbox_token', DB::raw('MAX(updated_at) as last_active'))
            ->where('sandbox_token', '!=', 'SBX-PUBLIC')
            ->groupBy('sandbox_token')
            ->orderByDesc('last_active')
            ->pluck('sandbox_token')
            ->all();

        if (count($activeTokens) > $maxActive) {
            $overflowTokens = array_slice($activeTokens, $maxActive);
            $deletedCount += $this->deleteSandboxes($overflowTokens);
        }

        return $deletedCount;
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function deleteSandboxes(array $tokens): int
    {
        if ($tokens === []) {
            return 0;
        }

        DB::transaction(function () use ($tokens): void {
            Booking::whereIn('sandbox_token', $tokens)->delete();
            Service::whereIn('sandbox_token', $tokens)->delete();
            Barber::whereIn('sandbox_token', $tokens)->delete();
        });

        return count($tokens);
    }

    /**
     * Seed barbers, services, and pre-filled initial appointments while keeping Andi 14:00 OPEN.
     *
     * @return array{seeded: bool, trace: array<int, array<string, mixed>>, duration_ms: float}
     */
    private function seedFreshDataset(string $sandboxToken, string $action): array
    {
        $startedAt = microtime(true);
        $todayStr = $this->nowOperational()->toDateString();
        $tomorrowStr = $this->nowOperational()->copy()->addDay()->toDateString();
        $defaultDemoDate = $this->resolveDefaultDemoDate()->toDateString();

        $seededCount = DB::transaction(function () use ($sandboxToken, $todayStr, $tomorrowStr): array {
            Booking::where('sandbox_token', $sandboxToken)->delete();
            Service::where('sandbox_token', $sandboxToken)->delete();
            Barber::where('sandbox_token', $sandboxToken)->delete();

            $barbers = [];
            foreach ($this->initialBarbersDefinition() as $def) {
                $barbers[$def['chair_code']] = Barber::create([
                    'sandbox_token' => $sandboxToken,
                    'chair_code' => $def['chair_code'],
                    'name' => $def['name'],
                    'specialty' => $def['specialty'],
                ]);
            }

            $services = [];
            foreach ($this->initialServicesDefinition() as $idx => $def) {
                $services[$idx] = Service::create([
                    'sandbox_token' => $sandboxToken,
                    'name' => $def['name'],
                    'duration_mins' => $def['duration_mins'],
                    'price' => $def['price'],
                ]);
            }

            // Pre-seeded realistic schedule on Today & Tomorrow.
            // IMPORTANT: Slot 14:00 for Andi (CHAIR 01) is intentionally left AVAILABLE
            // so HR can immediately complete the 40-second booking + double-booking test!
            $initialAppointments = [
                // Today's schedule
                ['chair' => 'CHAIR 01', 'service' => 0, 'date' => $todayStr, 'slot' => '10:00', 'customer' => 'Rizal Mahendra'],
                ['chair' => 'CHAIR 01', 'service' => 2, 'date' => $todayStr, 'slot' => '12:00', 'customer' => 'Dimas Arya'],
                ['chair' => 'CHAIR 01', 'service' => 1, 'date' => $todayStr, 'slot' => '16:00', 'customer' => 'Fajar Nugroho'],
                ['chair' => 'CHAIR 02', 'service' => 1, 'date' => $todayStr, 'slot' => '11:00', 'customer' => 'Hendra Kusuma'],
                ['chair' => 'CHAIR 02', 'service' => 3, 'date' => $todayStr, 'slot' => '15:00', 'customer' => 'Bima Pratama'],
                ['chair' => 'CHAIR 03', 'service' => 0, 'date' => $todayStr, 'slot' => '10:00', 'customer' => 'Bagas Saputra'],
                ['chair' => 'CHAIR 03', 'service' => 2, 'date' => $todayStr, 'slot' => '13:00', 'customer' => 'Yoga Permana'],

                // Tomorrow's schedule (Andi 14:00 intentionally OPEN!)
                ['chair' => 'CHAIR 01', 'service' => 0, 'date' => $tomorrowStr, 'slot' => '10:00', 'customer' => 'Arif Hidayat'],
                ['chair' => 'CHAIR 01', 'service' => 1, 'date' => $tomorrowStr, 'slot' => '12:00', 'customer' => 'Naufal Ramadhan'],
                ['chair' => 'CHAIR 01', 'service' => 2, 'date' => $tomorrowStr, 'slot' => '16:00', 'customer' => 'Ilham Saputra'],
                ['chair' => 'CHAIR 02', 'service' => 1, 'date' => $tomorrowStr, 'slot' => '11:00', 'customer' => 'Kevin Wijaya'],
                ['chair' => 'CHAIR 02', 'service' => 0, 'date' => $tomorrowStr, 'slot' => '14:00', 'customer' => 'Reza Mahesa'],
                ['chair' => 'CHAIR 03', 'service' => 3, 'date' => $tomorrowStr, 'slot' => '10:00', 'customer' => 'Taufik Akbar'],
                ['chair' => 'CHAIR 03', 'service' => 2, 'date' => $tomorrowStr, 'slot' => '15:00', 'customer' => 'Darmawan Putra'],
            ];

            $bookingCounter = 101;
            foreach ($initialAppointments as $item) {
                Booking::create([
                    'sandbox_token' => $sandboxToken,
                    'booking_code' => 'BRB-'.$bookingCounter++,
                    'barber_id' => $barbers[$item['chair']]->id,
                    'service_id' => $services[$item['service']]->id,
                    'customer_name' => $item['customer'],
                    'booking_date' => $item['date'],
                    'time_slot' => $item['slot'],
                    'status' => Booking::STATUS_CONFIRMED,
                ]);
            }

            return [
                'barbers' => count($barbers),
                'services' => count($services),
                'bookings' => count($initialAppointments),
            ];
        });

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        return [
            'seeded' => true,
            'duration_ms' => $durationMs,
            'trace' => [
                [
                    'step' => "{$action} SANDBOX",
                    'status' => 'ok',
                    'detail' => __('booking.api.seed_trace', [
                        'token' => $sandboxToken,
                        'barbers' => $seededCount['barbers'],
                        'services' => $seededCount['services'],
                        'bookings' => $seededCount['bookings'],
                    ]),
                ],
                [
                    'step' => 'UNIQUE INDEX ACTIVE',
                    'status' => 'info',
                    'detail' => __('booking.api.unique_active_trace', [
                        'date' => $defaultDemoDate,
                    ]),
                ],
            ],
        ];
    }

    /**
     * Build the full state payload for Blade bootstrap & JSON synchronization.
     *
     * @return array<string, mixed>
     */
    public function getStatePayload(string $sandboxToken, ?string $requestedDate = null): array
    {
        $now = $this->nowOperational();
        $today = $now->copy()->startOfDay();
        $defaultDate = $this->resolveDefaultDemoDate();

        $allowedDates = [
            [
                'date' => $today->toDateString(),
                'short_label' => __('booking.dates.today'),
                'full_label' => $this->formatLocalizedDate($today),
                'is_today' => true,
            ],
            [
                'date' => $today->copy()->addDay()->toDateString(),
                'short_label' => __('booking.dates.tomorrow'),
                'full_label' => $this->formatLocalizedDate($today->copy()->addDay()),
                'is_today' => false,
            ],
            [
                'date' => $today->copy()->addDays(2)->toDateString(),
                'short_label' => __('booking.dates.day_after_tomorrow'),
                'full_label' => $this->formatLocalizedDate($today->copy()->addDays(2)),
                'is_today' => false,
            ],
        ];

        $validDateStrings = array_column($allowedDates, 'date');
        $activeDate = ($requestedDate && in_array($requestedDate, $validDateStrings, true))
            ? $requestedDate
            : $defaultDate->toDateString();

        $barbers = Barber::where('sandbox_token', $sandboxToken)
            ->orderBy('id')
            ->get();

        $services = Service::where('sandbox_token', $sandboxToken)
            ->orderBy('id')
            ->get();

        $bookings = Booking::with(['barber', 'service'])
            ->where('sandbox_token', $sandboxToken)
            ->where('booking_date', $activeDate)
            ->where('status', Booking::STATUS_CONFIRMED)
            ->orderBy('time_slot')
            ->get();

        // Index bookings by barber_id + time_slot for O(1) lookup
        $bookingMap = [];
        foreach ($bookings as $b) {
            $bookingMap[$b->barber_id][$b->time_slot] = $b;
        }

        $operationalSlots = (array) config('booking.operational_slots', ['10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00']);
        $tz = $this->timezone();

        $barberPayload = [];
        $totalSlots = 0;
        $bookedCount = 0;
        $pastCount = 0;
        $availableCount = 0;

        foreach ($barbers as $barber) {
            $chairSlots = [];
            $chairBooked = 0;
            $chairAvailable = 0;

            foreach ($operationalSlots as $slot) {
                $totalSlots++;
                $slotDateTime = Carbon::createFromFormat('Y-m-d H:i', "{$activeDate} {$slot}", $tz);
                $isPast = $slotDateTime->lessThanOrEqualTo($now);
                $existing = $bookingMap[$barber->id][$slot] ?? null;

                if ($existing !== null) {
                    $status = 'booked';
                    $bookedCount++;
                    $chairBooked++;
                } elseif ($isPast) {
                    $status = 'past';
                    $pastCount++;
                } else {
                    $status = 'available';
                    $availableCount++;
                    $chairAvailable++;
                }

                $chairSlots[] = [
                    'time_slot' => $slot,
                    'status' => $status,
                    'is_past' => $isPast,
                    'booking' => $existing ? [
                        'id' => $existing->id,
                        'booking_code' => $existing->booking_code,
                        'customer_name' => $existing->customer_name,
                        'service_id' => $existing->service_id,
                        'service_name' => $existing->service?->name ?? '-',
                        'duration_mins' => $existing->service?->duration_mins ?? 45,
                        'price' => $existing->service?->price ?? 0,
                        'status' => $existing->status,
                        'created_at' => $existing->created_at?->setTimezone($tz)->format('H:i:s'),
                    ] : null,
                ];
            }

            $barberPayload[] = [
                'id' => $barber->id,
                'chair_code' => $barber->chair_code,
                'name' => $barber->name,
                'short_name' => explode(' ', $barber->name)[0],
                'specialty' => $barber->specialty,
                'booked_count' => $chairBooked,
                'available_count' => $chairAvailable,
                'total_slots' => count($operationalSlots),
                'slots' => $chairSlots,
            ];
        }

        // Compute a guaranteed past date+slot for the "Uji Jam Lewat (422)" edge-case button
        $pastTestTarget = [
            'booking_date' => $today->copy()->subDay()->toDateString(),
            'time_slot' => '10:00',
            'label' => __('booking.dates.yesterday_past_label'),
        ];
        if ($now->hour >= 11) {
            $pastTestTarget = [
                'booking_date' => $today->toDateString(),
                'time_slot' => '10:00',
                'label' => __('booking.dates.today_past_label'),
            ];
        }

        return [
            'sandbox_token' => $sandboxToken,
            'server_time' => $now->format('H:i'),
            'server_date' => $today->toDateString(),
            'timezone_label' => (string) config('booking.timezone_label', 'WIB'),
            'default_customer_name' => (string) config('booking.default_customer_name', 'Guest HR'),
            'active_date' => $activeDate,
            'default_demo_date' => $defaultDate->toDateString(),
            'shifted_to_tomorrow' => $defaultDate->toDateString() !== $today->toDateString(),
            'dates' => $allowedDates,
            'operational_slots' => $operationalSlots,
            'barbers' => $barberPayload,
            'services' => $services->map(fn (Service $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'duration_mins' => $s->duration_mins,
                'price' => $s->price,
            ])->values()->all(),
            'summary' => [
                'total_slots' => $totalSlots,
                'available_slots' => $availableCount,
                'booked_slots' => $bookedCount,
                'past_slots' => $pastCount,
                'occupancy_pct' => $totalSlots > 0 ? (int) round(($bookedCount / $totalSlots) * 100) : 0,
            ],
            'past_test_target' => $pastTestTarget,
            'schema_guard' => [
                'index_name' => 'bookings_barber_date_slot_unique',
                'columns' => ['barber_id', 'booking_date', 'time_slot'],
                'driver' => strtoupper((string) config('database.default')),
            ],
        ];
    }

    private function formatLocalizedDate(Carbon $date): string
    {
        $days = (array) __('booking.dates.days');
        $months = (array) __('booking.dates.months');

        return sprintf('%s, %d %s %d', $days[$date->dayOfWeek] ?? '', $date->day, $months[$date->month] ?? '', $date->year);
    }

    /**
     * @return array<int, array{chair_code: string, name: string, specialty: string}>
     */
    private function initialBarbersDefinition(): array
    {
        return [
            [
                'chair_code' => 'CHAIR 01',
                'name' => 'Andi Pratama',
                'specialty' => 'Classic Taper & Executive Pompadour',
            ],
            [
                'chair_code' => 'CHAIR 02',
                'name' => 'Budi Santoso',
                'specialty' => 'Precision Skin Fade & Beard Sculpting',
            ],
            [
                'chair_code' => 'CHAIR 03',
                'name' => 'Rama Wijaya',
                'specialty' => 'Textured Crop & Hot Towel Shave',
            ],
        ];
    }

    /**
     * @return array<int, array{name: string, duration_mins: int, price: int}>
     */
    private function initialServicesDefinition(): array
    {
        return [
            [
                'name' => 'Heritage Cut & Wash',
                'duration_mins' => 45,
                'price' => 55000,
            ],
            [
                'name' => 'Precision Skin Fade',
                'duration_mins' => 45,
                'price' => 65000,
            ],
            [
                'name' => 'Executive Cut + Beard Trim',
                'duration_mins' => 60,
                'price' => 85000,
            ],
            [
                'name' => 'Traditional Hot Towel Shave',
                'duration_mins' => 30,
                'price' => 40000,
            ],
        ];
    }
}
