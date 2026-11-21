<?php

namespace Database\Seeders;

use App\Services\BookingSandboxService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(BookingSandboxService::class)->ensureSeeded('SBX-PUBLIC');
    }
}
