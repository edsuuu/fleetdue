<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE rental_charges (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                rental_id INTEGER NOT NULL REFERENCES rentals (id) ON DELETE RESTRICT,
                kind TEXT NOT NULL CHECK (kind IN ('daily', 'extra_hours', 'extra_km', 'fuel', 'damage')),
                description TEXT NOT NULL,
                quantity INTEGER NOT NULL CHECK (quantity > 0),
                unit_cents INTEGER NOT NULL CHECK (unit_cents >= 0),
                total_cents INTEGER NOT NULL CHECK (total_cents = quantity * unit_cents),
                created_at DATETIME,
                updated_at DATETIME
            )
            SQL);

        DB::statement('CREATE INDEX rental_charges_rental ON rental_charges (rental_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_charges');
    }
};
