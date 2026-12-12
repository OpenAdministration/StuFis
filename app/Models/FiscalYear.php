<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, BudgetPlan> $budgetPlans
 */
#[Fillable([
    'id',
    'start_date',
    'end_date',
])]
#[Table(name: 'fiscal_year')]
class FiscalYear extends Model
{
    use HasFactory;

    #[\Override]
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /** Original plans only — amendments are rendered nested under their parent, not as siblings.
     * @return HasMany<BudgetPlan, $this> */
    public function budgetPlans(): HasMany
    {
        return $this->hasMany(BudgetPlan::class)->original();
    }

    /**
     * Human-readable label for the fiscal year's range.
     *
     * When both boundaries align to whole months (start on the 1st, end on the
     * last day of a month) the range is rendered compactly as localized
     * "MMM yy" per boundary (e.g. "Apr 22 – Mär 23"), collapsing to a single
     * token when start and end fall in the same month. Otherwise it falls back
     * to full "d.m.Y" dates.
     */
    public function label(): string
    {
        $start = $this->start_date;
        $end = $this->end_date;

        $wholeMonths = $start->isSameDay($start->copy()->startOfMonth())
            && $end->isSameDay($end->copy()->endOfMonth());

        if (! $wholeMonths) {
            return $start->format('d.m.Y').' – '.$end->format('d.m.Y');
        }

        if ($start->isSameMonth($end)) {
            return $start->translatedFormat('M y');
        }

        return $start->translatedFormat('M y').' – '.$end->translatedFormat('M y');
    }
}
