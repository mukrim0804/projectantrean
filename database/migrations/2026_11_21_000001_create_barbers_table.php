<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barbers', function (Blueprint $table): void {
            $table->id();
            $table->string('sandbox_token', 40)->index();
            $table->string('chair_code', 16);
            $table->string('name', 80);
            $table->string('specialty', 140);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barbers');
    }
};
