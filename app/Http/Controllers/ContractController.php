<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\InspectionKind;
use App\Domain\Plate;
use App\Models\Customer;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\Rental;
use App\Models\User;
use App\Services\CustomerPrivacy;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Contrato pronto para imprimir. Mostra o período combinado, que não muda com a devolução.
 */
final class ContractController
{
    public function show(int $rental, CustomerPrivacy $privacy): View
    {
        $contract = Rental::query()->with(['customer', 'vehicle.category'])->findOrFail($rental);

        abort_if(is_null($contract->contracted_ends_at), 404);

        $inspection = Inspection::query()->with('photos')->where('rental_id', $contract->id)->where('kind', InspectionKind::Pickup)->first();

        /** @var User $user */
        $user = Auth::user();
        /** @var Customer $customer */
        $customer = $contract->customer;

        return view('rentals.contract', [
            'company' => config()->array('fleetdue.company'),
            'privacyContact' => config()->string('fleetdue.privacy.contact'),
            'toleranceMinutes' => config()->integer('fleetdue.late_tolerance_minutes'),
            'extraHourDivisor' => config()->integer('fleetdue.extra_hour_divisor'),
            'customer' => [
                'name' => $customer->name,
                'cnh_category' => $customer->cnh_category,
                'cnh_expires_on' => $customer->cnh_expires_on?->format('d/m/Y'),
                'birth_date' => $customer->birth_date?->format('d/m/Y'),
                'phone' => $customer->phone,
                'email' => $customer->email,
                // Dado completo no papel: a leitura fica registrada no canal lgpd.
                ...$privacy->reveal($customer, $user),
            ],
            'vehicle' => [
                'plate' => Plate::format((string) $contract->vehicle?->plate),
                'name' => sprintf('%s %s', $contract->vehicle?->brand, $contract->vehicle?->model),
                'year' => $contract->vehicle?->year,
                'color' => $contract->vehicle?->color,
                'category' => $contract->vehicle?->category?->name,
            ],
            'rental' => [
                'id' => $contract->id,
                'starts_at' => $contract->starts_at->format('d/m/Y H:i'),
                'ends_at' => $contract->contracted_ends_at->format('d/m/Y H:i'),
                'estimated_total_cents' => $contract->estimated_total_cents,
                ...$contract->rate_snapshot,
            ],
            'inspection' => is_null($inspection) ? null : [
                'odometer_km' => $inspection->odometer_km,
                'fuel_eighths' => $inspection->fuel_eighths,
                'notes' => $inspection->notes,
                'checklist' => array_map(
                    fn (string $label, string $item): array => ['label' => $label, 'present' => $inspection->checklist[$item] ?? false],
                    Inspection::CHECKLIST,
                    array_keys(Inspection::CHECKLIST),
                ),
                'photos' => $inspection->photos->map(fn (InspectionPhoto $photo): array => [
                    'url' => route('photos.show', $photo),
                    'caption' => $photo->caption,
                ])->all(),
            ],
        ]);
    }
}
