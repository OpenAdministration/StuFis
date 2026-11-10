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

/**
 * App\Models\Legacy\BookingInstruction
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
 * @property BudgetItem $budgetItem
 * @property User $user
 * @property int $zahlung
 * @property int $beleg
 * @property int $by_user
 * @property int $done
 *
 * @method static Builder|BookingInstruction newModelQuery()
 * @method static Builder|BookingInstruction newQuery()
 * @method static Builder|BookingInstruction query()
 * @method static Builder|BookingInstruction whereBeleg($value)
 * @method static Builder|BookingInstruction whereBelegType($value)
 * @method static Builder|BookingInstruction whereByUser($value)
 * @method static Builder|BookingInstruction whereDone($value)
 * @method static Builder|BookingInstruction whereId($value)
 * @method static Builder|BookingInstruction whereZahlung($value)
 * @method static Builder|BookingInstruction whereZahlungType($value)
 *
 * @property string|null $instruct_date
 *
 * @method static Builder|BookingInstruction whereInstructDate($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['titel_id', 'user_id', 'kostenstelle', 'zahlung_id', 'zahlung_type', 'beleg_id', 'beleg_type', 'timestamp', 'comment', 'value', 'canceled'])]
#[Table(name: 'booking_instruction', key: 'uid')]
#[WithoutTimestamps]
class BookingInstruction extends Model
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
}
