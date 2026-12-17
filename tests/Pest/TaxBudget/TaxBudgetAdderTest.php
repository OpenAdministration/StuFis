<?php

namespace Tests\Pest\TaxBudget;

use App\Models\BudgetItem;
use App\Models\BudgetItemChange;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemChangeAction;
use App\Models\Setting;
use App\Models\TaxBudget;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Draft;
use App\States\BudgetPlan\Resolved;
use App\Support\Budget\TaxBudgetAdder;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * TaxBudgetAdder (OP#673): rates are matched by their stored value, a missing one takes the next free
 * Titelnummer, and in an amendment the budgets are drafted as additions whose tax links follow them
 * through apply and revert.
 */
uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->plan = BudgetPlan::create(['state' => Draft::class]);
});

function addTaxBudgets(BudgetPlan $plan, ?array $rates = null): int
{
    return resolve(TaxBudgetAdder::class)->add($plan, $rates);
}

/**
 * Tax rate per Titelnummer of the tax budgets living on $planId.
 *
 * @return array<string, string>
 */
function taxBudgetsOf(int $planId): array
{
    return TaxBudget::forPlan($planId)->with('budgetItem')->get()
        ->mapWithKeys(fn (TaxBudget $link): array => [$link->budgetItem->short_name => (string) $link->tax_percent])
        ->sortKeys()
        ->all();
}

function taxAmendmentOf(BudgetPlan $parent): BudgetPlan
{
    return BudgetPlan::create([
        'state' => Draft::class,
        'organization' => $parent->organization,
        'fiscal_year_id' => $parent->fiscal_year_id,
        'parent_plan_id' => $parent->id,
    ]);
}

function activateTaxAmendment(BudgetPlan $amendment): void
{
    $amendment->state->transitionTo(Resolved::class);
    $amendment->state->transitionTo(Approved::class);
    $amendment->refresh()->state->transitionTo(Active::class);
}

it('adds the Umsatzsteuer group and a budget per rate, returning the count added', function (): void {
    expect(addTaxBudgets($this->plan, [7, 19]))->toBe(2)
        ->and(BudgetItem::where('budget_plan_id', $this->plan->id)->where('short_name', 'A.99')->where('is_group', true)->exists())->toBeTrue()
        ->and(taxBudgetsOf($this->plan->id))->toBe(['A.99.1' => '7.00', 'A.99.2' => '19.00'])
        ->and(BudgetItem::where('budget_plan_id', $this->plan->id)->where('short_name', 'A.99.1')->value('name'))->toBe('7% Umsatzsteuer');
});

it('is idempotent: a repeated call adds nothing and returns 0', function (): void {
    expect(addTaxBudgets($this->plan, [7, 19]))->toBe(2)
        ->and(addTaxBudgets($this->plan, [7, 19]))->toBe(0)
        ->and(BudgetItem::where('budget_plan_id', $this->plan->id)->count())->toBe(3);
});

it('normalises the rates (dedupe, drop out-of-range, sort)', function (): void {
    expect(addTaxBudgets($this->plan, [19, 7, 7, 0, 100, 'x']))->toBe(2)
        ->and(taxBudgetsOf($this->plan->id))->toBe(['A.99.1' => '7.00', 'A.99.2' => '19.00']);
});

it('reads the rates from the tax.rates setting by default', function (): void {
    Setting::set('tax.rates', [5.5]);

    expect(addTaxBudgets($this->plan))->toBe(1)
        ->and(BudgetItem::where('budget_plan_id', $this->plan->id)->where('short_name', 'A.99.1')->value('name'))->toBe('5,5% Umsatzsteuer');
});

it('gives a rate added later the next free number, leaving the existing budgets alone', function (): void {
    addTaxBudgets($this->plan, [7, 19]);

    expect(addTaxBudgets($this->plan, [7, 16, 19]))->toBe(1)
        ->and(taxBudgetsOf($this->plan->id))->toBe(['A.99.1' => '7.00', 'A.99.2' => '19.00', 'A.99.3' => '16.00']);
});

it('drafts the tax budgets in an amendment; they reach the parent only while it is applied', function (): void {
    $parent = BudgetPlan::factory()->create(['state' => Active::class]);
    $amendment = taxAmendmentOf($parent);

    expect(addTaxBudgets($amendment, [7, 19]))->toBe(2)
        ->and(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('action', BudgetItemChangeAction::Add)->count())->toBe(3)
        ->and(taxBudgetsOf($parent->id))->toBe([])
        ->and(addTaxBudgets($amendment, [7, 19]))->toBe(0);

    activateTaxAmendment($amendment);

    expect(taxBudgetsOf($parent->id))->toBe(['A.99.1' => '7.00', 'A.99.2' => '19.00']);

    $amendment->refresh()->state->transitionTo(Approved::class);

    expect(taxBudgetsOf($parent->id))->toBe([])
        ->and(taxBudgetsOf($amendment->id))->toBe(['A.99.1' => '7.00', 'A.99.2' => '19.00']);
});

it('adds only the missing rate under the parent\'s existing tax group in an amendment', function (): void {
    $parent = BudgetPlan::create(['state' => Draft::class]);
    addTaxBudgets($parent, [7, 19]);
    $parent->update(['state' => Active::class]);
    $amendment = taxAmendmentOf($parent->fresh());

    expect(addTaxBudgets($amendment, [7, 16, 19]))->toBe(1);

    $added = BudgetItem::where('budget_plan_id', $amendment->id)->sole();
    expect($added->short_name)->toBe('A.99.3')
        ->and($added->parent_id)->toBe(BudgetItem::where('budget_plan_id', $parent->id)->where('short_name', 'A.99')->value('id'));

    activateTaxAmendment($amendment);

    expect(taxBudgetsOf($parent->id))->toBe(['A.99.1' => '7.00', 'A.99.2' => '19.00', 'A.99.3' => '16.00']);
});

it('takes a tax budget an amendment deletes away from the parent plan on apply', function (): void {
    $parent = BudgetPlan::create(['state' => Draft::class]);
    addTaxBudgets($parent, [7, 19]);
    $parent->update(['state' => Active::class]);
    $amendment = taxAmendmentOf($parent->fresh());

    BudgetItemChange::create([
        'budget_plan_id' => $amendment->id,
        'budget_item_id' => BudgetItem::where('budget_plan_id', $parent->id)->where('short_name', 'A.99.2')->value('id'),
        'action' => BudgetItemChangeAction::Delete,
    ]);
    activateTaxAmendment($amendment);

    expect(taxBudgetsOf($parent->id))->toBe(['A.99.1' => '7.00']);
});
