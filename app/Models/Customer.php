<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use SensitiveParameter;

/**
 * O Larastan lê as datas da migração como texto; o cast as entrega como data.
 *
 * @property CarbonImmutable|null $cnh_expires_on
 * @property CarbonImmutable|null $birth_date
 * @property CarbonImmutable|null $anonymized_at
 */
#[Fillable(['name', 'cpf', 'cnh_number', 'cnh_category', 'cnh_expires_on', 'birth_date', 'phone', 'email'])]
#[Hidden(['cpf', 'cpf_hash', 'cnh_number'])]
final class Customer extends Model implements AuditableContract
{
    use Auditable;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected array $auditExclude = [
        'name', 'cpf', 'cpf_hash', 'cnh_number', 'cnh_category', 'cnh_expires_on', 'birth_date', 'phone', 'email',
    ];

    public static function hashCpf(#[SensitiveParameter] string $digits): string
    {
        return hash_hmac('sha256', $digits, config()->string('app.key'));
    }

    /**
     * @return HasMany<Rental, $this>
     */
    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    protected static function booted(): void
    {
        self::saving(function (self $customer): void {
            if ($customer->isDirty('cpf')) {
                $customer->cpf_hash = is_null($customer->cpf) ? null : self::hashCpf($customer->cpf);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cpf' => 'encrypted',
            'cnh_number' => 'encrypted',
            'cnh_expires_on' => 'immutable_date',
            'birth_date' => 'immutable_date',
            'anonymized_at' => 'immutable_datetime',
        ];
    }
}
