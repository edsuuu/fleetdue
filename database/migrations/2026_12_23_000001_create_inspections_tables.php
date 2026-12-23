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
        DB::statement(<<<'SQL'
            CREATE TABLE inspections (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                rental_id INTEGER NOT NULL REFERENCES rentals (id) ON DELETE RESTRICT,
                kind TEXT NOT NULL CHECK (kind IN ('pickup', 'return')),
                odometer_km INTEGER NOT NULL CHECK (odometer_km >= 0),
                fuel_eighths INTEGER NOT NULL CHECK (fuel_eighths BETWEEN 0 AND 8),
                checklist TEXT NOT NULL,
                notes TEXT,
                user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
                created_at DATETIME,
                updated_at DATETIME,
                UNIQUE (rental_id, kind)
            )
            SQL);

        Schema::create('inspection_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->index()->constrained()->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('caption')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_photos');
        Schema::dropIfExists('inspections');
    }
};
