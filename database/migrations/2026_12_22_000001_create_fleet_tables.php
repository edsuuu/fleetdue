<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('km_per_day')->nullable();
            $table->unsignedInteger('extra_km_cents')->default(0);
            $table->unsignedInteger('fuel_eighth_cents')->default(0);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            CREATE TABLE rate_tiers (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                category_id INTEGER NOT NULL REFERENCES categories (id) ON DELETE CASCADE,
                min_days INTEGER NOT NULL CHECK (min_days >= 1),
                daily_cents INTEGER NOT NULL CHECK (daily_cents > 0),
                created_at DATETIME,
                updated_at DATETIME,
                UNIQUE (category_id, min_days)
            )
            SQL);

        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('plate', 7)->unique();
            $table->string('brand');
            $table->string('model');
            $table->unsignedSmallInteger('year');
            $table->string('color');
            $table->unsignedInteger('odometer_km')->default(0);
            $table->unsignedInteger('next_service_km')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('rate_tiers');
        Schema::dropIfExists('categories');
    }
};
