<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * Pares de ocupações do mesmo veículo que se cruzam, contados direto no banco.
 */
function countOverlaps(): int
{
    $occupations = "SELECT 'r' || id AS id, vehicle_id, starts_at, ends_at FROM rentals WHERE status <> 'cancelled'
        UNION ALL SELECT 'm' || id, vehicle_id, starts_at, ends_at FROM maintenances";

    return (int) DB::scalar(sprintf('SELECT count(*) FROM (%s) a JOIN (%s) b
        ON a.vehicle_id = b.vehicle_id AND a.id < b.id AND a.starts_at < b.ends_at AND a.ends_at > b.starts_at', $occupations, $occupations));
}
