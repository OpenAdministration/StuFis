<?php

namespace App\Support\Budget;

use App\Models\BudgetItem;
use App\Models\BudgetItemChange;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemChangeAction;
use App\Models\Enums\BudgetType;
use App\Models\Setting;
use App\Models\TaxBudget;
use Cknow\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * Adds the Umsatzsteuer group and one tax budget per configured rate (`tax.rates`) to a plan or an
 * amendment (OP#673). Idempotent: a rate is present when a budget of the plan carries it, whatever
 * its Titelnummer; a missing rate gets the next free number in the group, so a rate added
 * mid-year never takes over an existing budget.
 *
 * In an amendment the parent's live budgets count as present, and whatever is missing is drafted as
 * the amendment's own additions (with `add` change rows), exactly like the editor's "+" buttons.
 * On apply the budgets are re-homed onto the parent plan and their tax links follow them.
 */
class TaxBudgetAdder
{
    public const string GROUP_SHORT_NAME = 'A.99';

    public const string GROUP_NAME = 'Umsatzsteuer';

    /**
     * @param  list<int|float|string>|null  $rates  tax rates in percent; defaults to the `tax.rates` setting
     * @return int the number of tax budgets newly added
     */
    public function add(BudgetPlan $plan, ?array $rates = null): int
    {
        $rates = self::normalizeRates($rates ?? Setting::get('tax.rates') ?? []);
        $planIds = $plan->isAmendment() ? [$plan->parent_plan_id, $plan->id] : [$plan->id];

        return DB::transaction(function () use ($plan, $planIds, $rates): int {
            $present = TaxBudget::forPlan($planIds)->pluck('tax_percent')->map(fn (string $rate): float => (float) $rate);
            $missing = $rates->reject(fn (float $rate): bool => $present->contains(fn (float $have): bool => abs($have - $rate) < 0.005));

            if ($missing->isEmpty()) {
                return 0;
            }

            $group = $this->group($plan, $planIds);
            $usedNumbers = BudgetItem::whereIn('budget_plan_id', $planIds)
                ->where('short_name', 'like', self::GROUP_SHORT_NAME.'.%')
                ->pluck('short_name')
                ->map(fn (string $shortName): int => (int) substr($shortName, strlen(self::GROUP_SHORT_NAME) + 1))
                ->all();
            $position = (int) BudgetItem::whereIn('budget_plan_id', $planIds)->where('parent_id', $group->id)->max('position');

            foreach ($missing as $rate) {
                $number = 1;
                while (in_array($number, $usedNumbers, true)) {
                    $number++;
                }
                $usedNumbers[] = $number;

                $budget = $this->createItem($plan, [
                    'parent_id' => $group->id,
                    'short_name' => self::GROUP_SHORT_NAME.'.'.$number,
                    'name' => $this->budgetName($rate),
                    'is_group' => false,
                    'position' => ++$position,
                ]);
                TaxBudget::create(['budget_id' => $budget->id, 'tax_percent' => $rate]);
            }

            return $missing->count();
        });
    }

    /**
     * The rates as a clean list: numeric, 0 < rate < 100, rounded to two decimals, unique, ascending.
     *
     * @param  iterable<int|float|string>  $rates
     * @return Collection<int, float>
     */
    public static function normalizeRates(iterable $rates): Collection
    {
        return collect($rates)
            ->filter(fn (mixed $rate): bool => is_numeric($rate))
            ->map(fn (mixed $rate): float => round((float) $rate, 2))
            ->filter(fn (float $rate): bool => $rate > 0 && $rate < 100)
            ->unique()
            ->sort()
            ->values();
    }

    /** "7 %"-style label of a rate, German decimal comma (5,5 %). */
    public static function formatRate(float $rate): string
    {
        return Number::format($rate, maxPrecision: 2, locale: 'de').' %';
    }

    private function budgetName(float $rate): string
    {
        return Number::format($rate, maxPrecision: 2, locale: 'de').'% '.self::GROUP_NAME;
    }

    /**
     * The existing Umsatzsteuer group of the (overlaid) plan, or a new one appended to the expense roots.
     *
     * @param  list<int>  $planIds
     */
    private function group(BudgetPlan $plan, array $planIds): BudgetItem
    {
        $group = BudgetItem::whereIn('budget_plan_id', $planIds)
            ->where('short_name', self::GROUP_SHORT_NAME)
            ->where('is_group', true)
            ->first();

        return $group ?? $this->createItem($plan, [
            'parent_id' => null,
            'short_name' => self::GROUP_SHORT_NAME,
            'name' => self::GROUP_NAME,
            'is_group' => true,
            'position' => (int) BudgetItem::whereIn('budget_plan_id', $planIds)->whereNull('parent_id')
                ->where('budget_type', BudgetType::EXPENSE)->max('position') + 1,
        ]);
    }

    /**
     * An expense item on $plan; in an amendment drafted as its own addition.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createItem(BudgetPlan $plan, array $attributes): BudgetItem
    {
        $item = BudgetItem::create([
            ...$attributes,
            'budget_plan_id' => $plan->id,
            'budget_type' => BudgetType::EXPENSE,
            'value' => Money::EUR(0),
        ]);

        if ($plan->isAmendment()) {
            BudgetItemChange::create([
                'budget_plan_id' => $plan->id,
                'budget_item_id' => $item->id,
                'action' => BudgetItemChangeAction::Add,
            ]);
        }

        return $item;
    }
}
