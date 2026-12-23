<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SQL cru porque o Blueprint não escreve CHECK nem gatilho. Quem precisar alterar uma coluna
     * destas tabelas com Schema::table()->change() perde os dois: o Laravel recria a tabela.
     */
    public function up(): void
    {
        DB::statement(<<<SQL
            CREATE TABLE rentals (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                customer_id INTEGER NOT NULL REFERENCES customers (id) ON DELETE RESTRICT,
                vehicle_id INTEGER NOT NULL REFERENCES vehicles (id) ON DELETE RESTRICT,
                status TEXT NOT NULL CHECK (status IN ('reserved', 'open', 'closed', 'cancelled')),
                starts_at TEXT NOT NULL CHECK ({$this->canonical('starts_at')}),
                ends_at TEXT NOT NULL CHECK ({$this->canonical('ends_at')}),
                contracted_ends_at TEXT CHECK ({$this->canonical('contracted_ends_at')}),
                rate_snapshot TEXT NOT NULL,
                estimated_total_cents INTEGER NOT NULL CHECK (estimated_total_cents >= 0),
                total_cents INTEGER CHECK (total_cents >= 0),
                created_by INTEGER NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
                created_at DATETIME,
                updated_at DATETIME,
                CHECK (starts_at < ends_at)
            )
            SQL);

        DB::statement(<<<SQL
            CREATE TABLE maintenances (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                vehicle_id INTEGER NOT NULL REFERENCES vehicles (id) ON DELETE RESTRICT,
                starts_at TEXT NOT NULL CHECK ({$this->canonical('starts_at')}),
                ends_at TEXT NOT NULL CHECK ({$this->canonical('ends_at')}),
                kind TEXT NOT NULL,
                description TEXT,
                cost_cents INTEGER CHECK (cost_cents >= 0),
                odometer_km INTEGER CHECK (odometer_km >= 0),
                completed_at TEXT CHECK ({$this->canonical('completed_at')}),
                created_at DATETIME,
                updated_at DATETIME,
                CHECK (starts_at < ends_at)
            )
            SQL);

        DB::statement('CREATE INDEX rentals_vehicle_period ON rentals (vehicle_id, starts_at)');
        DB::statement('CREATE INDEX rentals_customer ON rentals (customer_id)');
        DB::statement('CREATE INDEX maintenances_vehicle_period ON maintenances (vehicle_id, starts_at)');
        DB::statement("CREATE UNIQUE INDEX rentals_one_open_per_vehicle ON rentals (vehicle_id) WHERE status = 'open'");

        foreach (['rentals' => "WHEN NEW.status <> 'cancelled'", 'maintenances' => ''] as $table => $condition) {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::unprepared($this->trigger($table, $event, $condition));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenances');
        Schema::dropIfExists('rentals');
    }

    private function canonical(string $column): string
    {
        return sprintf("strftime('%%Y-%%m-%%d %%H:%%M:%%S', %s) IS %s", $column, $column);
    }

    private function trigger(string $table, string $event, string $condition): string
    {
        $exceptItself = fn (string $occupied): string => $event === 'UPDATE' && $occupied === $table ? 'AND id <> OLD.id' : '';

        return <<<SQL
            CREATE TRIGGER {$table}_no_overlap_{$event} BEFORE {$event} ON {$table} {$condition}
            BEGIN
                SELECT RAISE(ABORT, 'vehicle_period_conflict') WHERE EXISTS (
                    SELECT 1 FROM rentals
                    WHERE vehicle_id = NEW.vehicle_id AND status <> 'cancelled'
                        AND starts_at < NEW.ends_at AND ends_at > NEW.starts_at {$exceptItself('rentals')}
                ) OR EXISTS (
                    SELECT 1 FROM maintenances
                    WHERE vehicle_id = NEW.vehicle_id
                        AND starts_at < NEW.ends_at AND ends_at > NEW.starts_at {$exceptItself('maintenances')}
                );
            END
            SQL;
    }
};
