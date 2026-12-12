<?php

namespace App\Models\Legacy;

use Database\Factories\Legacy\BankTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * App\Models\Legacy\KontoTransaction
 *
 * @property int $id
 * @property int $konto_id
 * @property string $date
 * @property string $valuta
 * @property string $type
 * @property string $empf_iban
 * @property string $empf_bic
 * @property string $empf_name
 * @property float $primanota
 * @property float $value
 * @property float $saldo
 * @property string $zweck
 * @property string $comment
 * @property string $customer_ref
 * @property BankAccount $finanzformularKontoType
 * @property-read BankAccount $konto
 *
 * @method static Builder|BankTransaction newModelQuery()
 * @method static Builder|BankTransaction newQuery()
 * @method static Builder|BankTransaction query()
 * @method static Builder|BankTransaction whereComment($value)
 * @method static Builder|BankTransaction whereCustomerRef($value)
 * @method static Builder|BankTransaction whereDate($value)
 * @method static Builder|BankTransaction whereEmpfBic($value)
 * @method static Builder|BankTransaction whereEmpfIban($value)
 * @method static Builder|BankTransaction whereEmpfName($value)
 * @method static Builder|BankTransaction whereId($value)
 * @method static Builder|BankTransaction whereKontoId($value)
 * @method static Builder|BankTransaction wherePrimanota($value)
 * @method static Builder|BankTransaction whereSaldo($value)
 * @method static Builder|BankTransaction whereType($value)
 * @method static Builder|BankTransaction whereValue($value)
 * @method static Builder|BankTransaction whereValuta($value)
 * @method static Builder|BankTransaction whereZweck($value)
 *
 * @property-read BankAccount $account
 *
 * @method static BankTransactionFactory factory($count = null, $state = [])
 *
 * @mixin \Eloquent
 */
#[Fillable(['date', 'valuta', 'type', 'empf_iban', 'empf_bic', 'empf_name', 'primanota', 'value', 'saldo', 'zweck', 'comment', 'customer_ref'])]
#[Table(name: 'konto')]
#[WithoutTimestamps]
class BankTransaction extends Model
{
    use HasFactory;

    #[\Override]
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'valuta' => 'date',
        ];
    }

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'konto_id');
    }

    /**
     * konto has a composite primary key (id, konto_id); a booking references it via the
     * pair (zahlung_id, zahlung_type). The zahlung_type constraint is required to disambiguate.
     *
     * WARNING: lazy access only. The constraint reads $this->konto_id, which is null when
     * Eloquent builds eager-load constraints, so BankTransaction::with('bookings') silently
     * returns empty results. Use lazy access ($transaction->bookings) until composite-key
     * relation support (e.g. awobaz/compoships) is added in the overhaul.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'zahlung_id')->where('zahlung_type', $this->konto_id);
    }

    protected function name(): Attribute
    {
        $account_name = $this->account->short;
        $id = $this->id;

        return new Attribute(get: fn (): string => "$account_name$id");
    }

    public function getLabels(): array
    {
        $labels = [];

        foreach ($this->getFillable() as $attribute) {
            $labels[$attribute] = 'konto.label.transaction.'.$attribute;
        }

        return $labels;
    }
}
