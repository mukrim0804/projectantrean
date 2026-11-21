<?php

namespace App\Console\Commands;

use App\Services\BookingSandboxService;
use Illuminate\Console\Command;

class PruneBookingSandboxesCommand extends Command
{
    protected $signature = 'booking:prune-sandboxes {--hours= : Override TTL hours before sandboxes are deleted}';

    protected $description = 'Prune expired or excess Zero-Auth Barbershop Booking sandbox rows to keep the database compact';

    public function handle(BookingSandboxService $sandboxService): int
    {
        $hours = $this->option('hours') !== null
            ? max(1, (int) $this->option('hours'))
            : (int) config('booking.sandbox_ttl_hours', 24);

        $deleted = $sandboxService->pruneStaleSandboxes(force: true, ttlHours: $hours);

        $this->info("Pruned {$deleted} expired/excess booking sandbox(es) (TTL {$hours}h).");

        return self::SUCCESS;
    }
}
