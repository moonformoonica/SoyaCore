<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $customer_id
 * @property int $poin
 * @property ?Carbon $poin_kedaluwarsa_pada Null = belum berlaku kedaluwarsa (saldo lama).
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read Customer $customer
 */
class Loyalty extends Model
{
    protected $table = 'loyalty';

    public const POIN_BONUS_DAFTAR = 50;

    /** Masa berlaku dihitung dari transaksi terakhir. */
    public const BULAN_KEDALUWARSA = 12;

    protected $fillable = [
        'customer_id',
        'poin',
        'poin_kedaluwarsa_pada',
    ];

    protected $casts = [
        'poin' => 'integer',
        'poin_kedaluwarsa_pada' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    // Null = saldo lama, tidak berlaku kedaluwarsa.
    public function sudahKedaluwarsa(): bool
    {
        return $this->poin_kedaluwarsa_pada !== null
            && $this->poin_kedaluwarsa_pada->isPast();
    }

    public function poinBerlaku(): int
    {
        return $this->sudahKedaluwarsa() ? 0 : (int) $this->poin;
    }

    public function hanguskanBilaKedaluwarsa(): void
    {
        if (! $this->sudahKedaluwarsa()) {
            return;
        }

        $this->forceFill(['poin' => 0, 'poin_kedaluwarsa_pada' => null])->save();
    }

    public static function bukaUntuk(Customer $customer): self
    {
        $bonus = $customer->wasRecentlyCreated ? self::POIN_BONUS_DAFTAR : 0;

        return self::firstOrCreate(
            ['customer_id' => $customer->id],
            [
                'poin' => $bonus,
                'poin_kedaluwarsa_pada' => $bonus > 0 ? now()->addMonths(self::BULAN_KEDALUWARSA) : null,
            ],
        );
    }
}
