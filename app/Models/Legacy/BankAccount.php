<?php

namespace App\Models\Legacy;

use Database\Factories\Legacy\BankAccountFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * App\Models\Legacy\Konto
 *
 * @property int $id
 * @property string $name
 * @property string $short
 * @property string $sync_from
 * @property string $sync_until
 * @property string $iban
 * @property string $last_sync
 * @property Collection $csv_import_settings
 * @property BankTransaction[] $kontos
 * @property-read \Illuminate\Database\Eloquent\Collection<int, BankTransaction> $kontoTransactions
 * @property-read int|null $konto_transactions_count
 *
 * @method static Builder|BankAccount newModelQuery()
 * @method static Builder|BankAccount newQuery()
 * @method static Builder|BankAccount query()
 * @method static Builder|BankAccount whereIban($value)
 * @method static Builder|BankAccount whereId($value)
 * @method static Builder|BankAccount whereLastSync($value)
 * @method static Builder|BankAccount whereName($value)
 * @method static Builder|BankAccount whereShort($value)
 * @method static Builder|BankAccount whereSyncFrom($value)
 * @method static Builder|BankAccount whereSyncUntil($value)
 *
 * @property int $manually_enterable
 * @property-read \Illuminate\Database\Eloquent\Collection<int, BankTransaction> $bankTransactions
 * @property-read int|null $bank_transactions_count
 *
 * @method static BankAccountFactory factory($count = null, $state = [])
 * @method static Builder|BankAccount whereCsvImportSettings($value)
 * @method static Builder|BankAccount whereManuallyEnterable($value)
 *
 * @mixin \Eloquent
 */
class BankAccount extends Model
{
    use HasFactory;

    public $timestamps = false;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'konto_type';

    /**
     * @var array
     */
    protected $fillable = ['name', 'short', 'sync_from', 'sync_until', 'iban', 'last_sync', 'csv_import_settings', 'manually_enterable'];

    #[\Override]
    public function casts(): array
    {
        return [
            'manually_enterable' => 'boolean',
        ];
    }

    protected function csvImportSettings(): Attribute
    {
        return Attribute::make(
            get: static function (?string $value) {
                if (in_array($value, [null, '', '0'], true)) {
                    return [];
                }

                return json_decode($value, true);
            },
            set: static fn (array|Collection $value) => json_encode($value),
        );
    }

    /** The IBAN in groups of four ("DE89 3704 0044 …"), as printed on bank statements; null without one. */
    public function formattedIban(): ?string
    {
        if (blank($this->iban)) {
            return null;
        }

        return trim(chunk_split(str_replace(' ', '', $this->iban), 4, ' '));
    }

    public function bankTransactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class, 'konto_id');
    }
}
