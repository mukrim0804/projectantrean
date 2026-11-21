<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('sandbox_token', 40)->index();
            $table->string('booking_code', 20);
            $table->foreignId('barber_id')->constrained('barbers')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->string('customer_name', 80);
            $table->date('booking_date');
            $table->string('time_slot', 5);
            $table->string('status', 20)->default('confirmed');
            $table->timestamps();

            // Composite Unique Index: enforces anti-double-booking at the database engine level
            // even when two parallel requests arrive in the exact same millisecond.
            $table->unique(
                ['barber_id', 'booking_date', 'time_slot'],
                'bookings_barber_date_slot_unique'
            );

            $table->index(['sandbox_token', 'booking_date'], 'bookings_sandbox_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
