<?php

namespace Tests\Pest\TaxBudget;

use App\Livewire\BudgetPlan\MountPlanModal;
use App\Livewire\BudgetPlan\RowMenu;
use App\Models\BudgetItem;
use App\Models\BudgetItemChange;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemChangeAction;
use App\Models\Setting;
use App\Models\TaxBudget;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Draft;
use App\Support\Budget\TaxBudgetAdder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

/**
 * Tax budgets in the two editors (OP#673): the add button sits with the expense side's add actions
 * in both, tax budgets carry their own icon, and neither they nor the group holding them can be
 * converted, mounted or copied.
 */
uses(DatabaseTransactions::class);

beforeEach(function (): void {
    Setting::set('tax.active', true);
    Setting::set('tax.rates', [7, 19]);
    $this->actingAs(budgetManager());
});

/** A Draft plan with the tax budgets. */
function taxEditorPlan(): BudgetPlan
{
    $plan = BudgetPlan::create(['state' => Draft::class]);
    resolve(TaxBudgetAdder::class)->add($plan);

    return $plan;
}

function taxEditorItem(BudgetPlan $plan, string $shortName): BudgetItem
{
    return BudgetItem::where('budget_plan_id', $plan->id)->where('short_name', $shortName)->firstOrFail();
}

function taxEditorAmendment(BudgetPlan $parent): BudgetPlan
{
    return BudgetPlan::create(['state' => Draft::class, 'parent_plan_id' => $parent->id]);
}

it('offers the tax button on both sides and marks tax budgets', function (): void {
    $plan = taxEditorPlan();
    // only the open tab renders, so each side is checked on its own tab
    $lw = Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id]);
    expect(substr_count($lw->html(), __('budget-plan.edit.add-tax-budgets')))->toBe(1);

    $html = $lw->set('tab', 'out')->html();
    expect(substr_count($html, __('budget-plan.edit.add-tax-budgets')))->toBe(1)
        ->and(substr_count($html, 'title="'.__('budget-plan.edit.tax-budget').'"'))->toBe(2);

    // the row menu (one shared component) shows the locked entries for a tax budget
    Livewire::test(RowMenu::class, ['planId' => $plan->id])
        ->dispatch('row-menu', itemId: taxEditorItem($plan, 'A.99.1')->id)
        ->assertSeeHtml(e(__('budget-plan.edit.tax-locked')))
        ->assertDontSeeHtml('$parent.copyItem(');
});

it('switches to the expense tab when the tax budgets are added from the income tab', function (): void {
    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => BudgetPlan::create(['state' => Draft::class])->id])
        ->assertSet('tab', 'in')
        ->call('addTaxBudgets')
        ->assertSet('tab', 'out');
});

it('hides the tax button while the tax feature is off', function (): void {
    Setting::set('tax.active', false);

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => BudgetPlan::create(['state' => Draft::class])->id])
        ->assertDontSee(__('budget-plan.edit.add-tax-budgets'));
});

it('refuses to convert or copy a tax budget or its group in the plan editor', function (string $action, string $shortName): void {
    $plan = taxEditorPlan();
    $countBefore = BudgetItem::where('budget_plan_id', $plan->id)->count();

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->call($action, taxEditorItem($plan, $shortName)->id)
        ->assertForbidden();

    expect(BudgetItem::where('budget_plan_id', $plan->id)->count())->toBe($countBefore)
        ->and(taxEditorItem($plan, $shortName)->is_group)->toBe($shortName === 'A.99');
})->with([
    'budget to group' => ['convertToGroup', 'A.99.1'],
    'copy budget' => ['copyItem', 'A.99.1'],
    'copy group' => ['copyItem', 'A.99'],
    'inverse copy of the group' => ['copyInverse', 'A.99'],
    'empty the group' => ['convertToBudget', 'A.99'],
]);

it('refuses to mount a tax budget', function (): void {
    $plan = taxEditorPlan();

    Livewire::test(MountPlanModal::class, ['planId' => $plan->id])
        ->call('arm', taxEditorItem($plan, 'A.99.1')->id)
        ->assertForbidden();
});

it('drafts the tax budgets from the amendment editor', function (): void {
    $parent = BudgetPlan::factory()->create(['state' => Active::class]);
    $amendment = taxEditorAmendment($parent);

    Livewire::test('pages::budget-plan.amendment-edit', ['plan_id' => $parent->id, 'amendment_id' => $amendment->id])
        ->assertSet('tab', 'in')
        ->assertSee(__('budget-plan.edit.add-tax-budgets'))
        ->call('addTaxBudgets')
        ->assertHasNoErrors()
        ->assertSet('tab', 'out');

    expect(TaxBudget::forPlan($amendment->id)->count())->toBe(2)
        ->and(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('action', BudgetItemChangeAction::Add)->count())->toBe(3);
});

it('refuses to convert a tax budget the amendment added itself', function (): void {
    $parent = BudgetPlan::factory()->create(['state' => Active::class]);
    $amendment = taxEditorAmendment($parent);
    resolve(TaxBudgetAdder::class)->add($amendment);

    Livewire::test('pages::budget-plan.amendment-edit', ['plan_id' => $parent->id, 'amendment_id' => $amendment->id])
        ->call('convertToGroup', taxEditorItem($amendment, 'A.99.1')->id)
        ->assertForbidden();

    expect(taxEditorItem($amendment, 'A.99.1')->is_group)->toBeFalse();
});

it('marks tax budgets with their own icon in the plan view', function (): void {
    $html = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => taxEditorPlan()->id])->html();

    expect(substr_count($html, 'title="'.__('budget-plan.edit.tax-budget').'"'))->toBe(2);
});
