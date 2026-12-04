<?php

namespace App\Models\Legacy;

use App\Models\BudgetItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/**
 * App\Models\Legacy\Booking
 *
 * @property int $id
 * @property int $titel_id
 * @property int $user_id
 * @property int $kostenstelle
 * @property int $zahlung_id
 * @property int $zahlung_type
 * @property int $beleg_id
 * @property string $beleg_type
 * @property string $timestamp
 * @property string $comment
 * @property float $value
 * @property int $canceled
 * @property User $user
 * @property-read BudgetItem $budgetItem
 *
 * @method static Builder|Booking newModelQuery()
 * @method static Builder|Booking newQuery()
 * @method static Builder|Booking query()
 * @method static Builder|Booking whereBelegId($value)
 * @method static Builder|Booking whereBelegType($value)
 * @method static Builder|Booking whereCanceled($value)
 * @method static Builder|Booking whereComment($value)
 * @method static Builder|Booking whereId($value)
 * @method static Builder|Booking whereKostenstelle($value)
 * @method static Builder|Booking whereTimestamp($value)
 * @method static Builder|Booking whereTitelId($value)
 * @method static Builder|Booking whereUserId($value)
 * @method static Builder|Booking whereValue($value)
 * @method static Builder|Booking whereZahlungId($value)
 * @method static Builder|Booking whereZahlungType($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['titel_id', 'user_id', 'kostenstelle', 'zahlung_id', 'zahlung_type', 'beleg_id', 'beleg_type', 'timestamp', 'comment', 'value', 'canceled'])]
#[Table(name: 'booking')]
#[WithoutTimestamps]
class Booking extends Model
{
    /**
     * @return BelongsTo<BudgetItem, $this>
     */
    public function budgetItem(): BelongsTo
    {
        return $this->belongsTo(BudgetItem::class, 'titel_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ExpenseReceiptPost, $this>
     */
    public function expensesReceiptPost(): BelongsTo
    {
        return $this->belongsTo(ExpenseReceiptPost::class, 'beleg_id');
    }

    /**
     * @return HasOneThrough<ExpenseReceipt, ExpenseReceiptPost, $this>
     */
    public function expenseReceipt(): HasOneThrough
    {
        return $this->hasOneThrough(ExpenseReceipt::class, ExpenseReceiptPost::class, 'beleg_id', 'id');
    }

    public function expense(): BelongsTo
    {
        // this is probably not very performant...
        return $this->expensesReceiptPost->expensesReceipt->expense();
    }

    /**
     * konto has a composite primary key (id, konto_id), referenced here via the pair
     * (zahlung_id, zahlung_type). The konto_id constraint is required to disambiguate.
     *
     * WARNING: lazy access only. The constraint reads $this->zahlung_type, which is null
     * when Eloquent builds eager-load constraints, so Booking::with('bankTransaction')
     * silently returns empty results. Use lazy access ($booking->bankTransaction) until
     * composite-key relation support (e.g. awobaz/compoships) is added in the overhaul.
     *
     * @return BelongsTo<BankTransaction, $this>
     */
    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'zahlung_id')->where('konto_id', $this->zahlung_type);
    }
}
