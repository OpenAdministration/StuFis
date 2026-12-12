<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Marks a budget as a tax budget (Umsatzsteuer-Titel) with its tax rate. The plan is the budget's
 * plan, never stored here, so the link follows the budget through an amendment's apply/revert
 * (OP#673). Tax budgets are added by App\Support\Budget\TaxBudgetAdder.
 *
 * @property int $id
 * @property int $budget_id
 * @property string $tax_percent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BudgetItem $budgetItem
 *
 * @method static Builder<static>|TaxBudget forPlan(int|array $planIds)
 */
#[Fillable([
    'budget_id',
    'tax_percent',
])]
#[Table(name: 'tax_budget')]
class TaxBudget extends Model
{
    #[\Override]
    protected function casts(): array
    {
        return [
            'tax_percent' => 'decimal:2',
        ];
    }

    /**
     * Tax budgets whose budget item lives on one of the given plans.
     *
     * @param  int|list<int>  $planIds
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function forPlan(Builder $query, int|array $planIds): void
    {
        $query->whereHas('budgetItem', fn (Builder $budget) => $budget->whereIn('budget_plan_id', (array) $planIds));
    }

    /**
     * @return BelongsTo<BudgetItem, $this>
     */
    public function budgetItem(): BelongsTo
    {
        return $this->belongsTo(BudgetItem::class, 'budget_id');
    }
}
