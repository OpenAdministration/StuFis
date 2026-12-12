<?php

namespace App\Rules;

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A Titelnummer (short_name) must not already be used by another budget item of $plan — for an
 * amendment also not by its base plan's items, which its additions are merged into on apply
 * (OP#584). A blank Titelnummer never counts as taken (mirrors BudgetPlanItemRule).
 */
class UniqueBudgetNumberRule implements ValidationRule
{
    public function __construct(private readonly BudgetPlan $plan, private readonly ?int $ignoreItemId = null) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $taken = BudgetItem::query()
            ->whereIn('budget_plan_id', array_filter([$this->plan->id, $this->plan->parent_plan_id]))
            ->where('short_name', $value)
            ->when($this->ignoreItemId !== null, fn ($query) => $query->whereKeyNot($this->ignoreItemId))
            ->exists();

        if ($taken) {
            $fail(__('budget-plan.edit.short-name-taken', ['titel' => $value]));
        }
    }
}
