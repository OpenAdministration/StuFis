<?php

use App\Livewire\BudgetPlan\MountPlanModal;
use App\Livewire\BudgetPlan\RowMenu;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemKind;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Declined;
use App\States\BudgetPlan\Draft;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

function planWithIncome(int $euros): BudgetPlan
{
    $plan = BudgetPlan::create(['state' => Draft::class]);
    $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0,
        'short_name' => 'E1', 'value' => Money::EUR($euros, true),
    ]);

    return $plan;
}

function mountInto(BudgetPlan $parent, BudgetPlan $sub, BudgetType $side): void
{
    $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => $side, 'position' => 0,
        'referenced_plan_id' => $sub->id,
    ]);
}

it('resolves a mount item to the referenced plan side total', function (): void {
    $sub = planWithIncome(500);
    $parent = BudgetPlan::create(['state' => Draft::class]);
    mountInto($parent, $sub, BudgetType::INCOME);

    $mount = $parent->rootBudgetItems()->first();

    expect($mount->kind())->toBe(BudgetItemKind::Mount)
        ->and($mount->isMount())->toBeTrue()
        ->and($mount->effectiveValue()->getAmount())->toBe('50000'); // 500 € = 50000 cents

    // parent income rolls up the sub-plan; only the income side is pulled
    expect($parent->incomeTotal()->getAmount())->toBe('50000')
        ->and($parent->expenseTotal()->getAmount())->toBe('0');
});

it('rolls up live when the sub-plan changes', function (): void {
    $sub = planWithIncome(500);
    $parent = BudgetPlan::create(['state' => Draft::class]);
    mountInto($parent, $sub, BudgetType::INCOME);

    expect($parent->incomeTotal()->getAmount())->toBe('50000');

    $sub->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 1,
        'short_name' => 'E2', 'value' => Money::EUR(100, true),
    ]);

    expect($parent->incomeTotal()->getAmount())->toBe('60000'); // now 600 €
});

it('rolls a nested mount up through its group and the plan total', function (): void {
    $sub = planWithIncome(500);
    $parent = BudgetPlan::create(['state' => Draft::class]);

    $group = $parent->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);
    $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::INCOME,
        'position' => 0, 'short_name' => 'E1.1', 'value' => Money::EUR(200, true),
    ]);
    $group->children()->create([ // a mount nested inside the group
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::INCOME,
        'position' => 1, 'short_name' => 'E1.2', 'referenced_plan_id' => $sub->id,
    ]);

    // group = 200 € leaf + 500 € mounted sub-plan = 700 €, and so is the plan income total
    expect($group->fresh()->effectiveValue()->getAmount())->toBe('70000')
        ->and($parent->incomeTotal()->getAmount())->toBe('70000');
});

it('transforms a nested budget item into a mount via the editor', function (): void {
    $this->actingAs(budgetManager());

    $sub = planWithIncome(500);
    $parent = BudgetPlan::create(['state' => Draft::class]);
    $group = $parent->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);
    $leaf = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::INCOME,
        'position' => 0, 'short_name' => 'E1.1',
    ]);

    Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $leaf->id)
        ->set('referencedPlanId', $sub->id)
        ->call('convertToMount')
        ->assertHasNoErrors();

    expect($leaf->fresh()->isMount())->toBeTrue()
        ->and($parent->incomeTotal()->getAmount())->toBe('50000'); // nested mount rolls up
});

it('mounts a plan via the editor and rolls the total up', function (): void {
    $this->actingAs(budgetManager());

    $sub = planWithIncome(500);
    $parent = BudgetPlan::create(['state' => Draft::class]);
    $root = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);

    Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $root->id)
        ->set('referencedPlanId', $sub->id)
        ->call('convertToMount')
        ->assertHasNoErrors();

    expect($root->fresh()->isMount())->toBeTrue()
        ->and($root->fresh()->referenced_plan_id)->toBe($sub->id)
        ->and($parent->incomeTotal()->getAmount())->toBe('50000');
});

it('loads mount candidates excluding self and cycle-creating plans', function (): void {
    $this->actingAs(budgetManager());

    $parent = BudgetPlan::create(['state' => Draft::class, 'organization' => 'Parent']);
    $ok = BudgetPlan::create(['state' => Draft::class, 'organization' => 'Mountable']);
    $cycle = BudgetPlan::create(['state' => Draft::class, 'organization' => 'WouldCycle']);
    mountInto($cycle, $parent, BudgetType::INCOME); // $cycle already reaches $parent

    $root = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);

    $candidates = Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $root->id)
        ->viewData('candidates');
    $ids = collect($candidates)->pluck('id');

    expect($ids)->toContain($ok->id)
        ->and($ids)->not->toContain($parent->id)  // self excluded
        ->and($ids)->not->toContain($cycle->id);   // would-cycle excluded
});

it('only offers mount candidates from the same fiscal year', function (): void {
    $this->actingAs(budgetManager());

    $fy1 = FiscalYear::factory()->create();
    $fy2 = FiscalYear::factory()->create();
    $parent = BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => $fy1->id]);
    $same = BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => $fy1->id, 'organization' => 'Same year']);
    $other = BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => $fy2->id, 'organization' => 'Other year']);

    $root = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);

    $ids = collect(Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $root->id)
        ->viewData('candidates'))->pluck('id');

    expect($ids)->toContain($same->id)->and($ids)->not->toContain($other->id);
});

it('rejects mounting a plan that would create a cycle', function (): void {
    $this->actingAs(budgetManager());

    $a = BudgetPlan::create(['state' => Draft::class]);
    $b = BudgetPlan::create(['state' => Draft::class]);
    mountInto($b, $a, BudgetType::INCOME); // B already mounts A
    $root = $a->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);

    Livewire::test(MountPlanModal::class, ['planId' => $a->id])
        ->dispatch('mount-plan', itemId: $root->id)
        ->set('referencedPlanId', $b->id)
        ->call('convertToMount');

    expect($root->fresh()->isMount())->toBeFalse(); // mounting B into A would cycle -> rejected
});

it('neither offers nor mounts a Declined plan', function (): void {
    $this->actingAs(budgetManager());

    $parent = BudgetPlan::create(['state' => Draft::class]);
    $declined = BudgetPlan::create(['state' => Declined::class, 'organization' => 'Abgelehnt']);
    $root = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);

    $component = Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $root->id);
    expect(collect($component->viewData('candidates'))->pluck('id'))->not->toContain($declined->id);

    // OP#589: the picked id comes from the browser, so a plan outside the picker is refused
    $component->set('referencedPlanId', $declined->id)
        ->call('convertToMount')
        ->assertForbidden();

    expect($root->fresh()->isMount())->toBeFalse();
});

it('refuses mounting a plan from another fiscal year even when sent directly', function (): void {
    $this->actingAs(budgetManager());

    $parent = BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => FiscalYear::factory()->create()->id]);
    $other = BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => FiscalYear::factory()->create()->id]);
    $root = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);

    Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $root->id)
        ->set('referencedPlanId', $other->id)
        ->call('convertToMount')
        ->assertForbidden();

    expect($root->fresh()->isMount())->toBeFalse();
});

it('detects reference cycles (self and transitive)', function (): void {
    $a = BudgetPlan::create(['state' => Draft::class]);
    $b = BudgetPlan::create(['state' => Draft::class]);
    mountInto($a, $b, BudgetType::INCOME); // A mounts B

    expect($a->reachesPlan($a->id))->toBeTrue()   // self
        ->and($a->reachesPlan($b->id))->toBeTrue()  // A -> B
        ->and($b->reachesPlan($a->id))->toBeFalse(); // B does not reach A (yet)
});

it('arms the mount picker from the row menu event and tells the editor to reload after mounting', function (): void {
    $this->actingAs(budgetManager());
    $sub = planWithIncome(500);
    $parent = BudgetPlan::create(['state' => Draft::class]);
    $root = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);

    Livewire::test(RowMenu::class, ['planId' => $parent->id])
        ->dispatch('row-menu', itemId: $root->id)
        ->assertSeeHtml("\$dispatch('mount-plan', { itemId: {$root->id} })")
        ->assertDontSeeHtml('openMountPicker');

    Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->assertViewHas('candidates', null)
        ->dispatch('mount-plan', itemId: $root->id)
        ->set('referencedPlanId', $sub->id)
        ->call('convertToMount')
        ->assertDispatched('budget-item-mounted')
        ->assertSet('itemId', null);
});

it('refuses to arm the mount picker for an item of another plan or for a non-officer', function (): void {
    $parent = BudgetPlan::create(['state' => Draft::class]);
    $other = planWithIncome(100);

    $this->actingAs(budgetManager());
    Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $other->budgetItems()->first()->id)
        ->assertNotFound();

    $own = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);
    $this->actingAs(user());
    Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $own->id)
        ->assertForbidden();
});

it('refuses the mount picker once the plan is no longer editable, at arming and at write time', function (): void {
    $this->actingAs(budgetManager());
    $sub = planWithIncome(500);
    $parent = BudgetPlan::create(['state' => Draft::class]);
    $root = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);
    $picker = Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $root->id)
        ->set('referencedPlanId', $sub->id);

    $parent->update(['state' => Approved::class]);

    $picker->call('convertToMount')->assertForbidden();
    expect($root->fresh()->isMount())->toBeFalse();

    Livewire::test(MountPlanModal::class, ['planId' => $parent->id])
        ->dispatch('mount-plan', itemId: $root->id)
        ->assertForbidden();
});

it('mounts a title added in an amendment, but never a base title (OP#596)', function (): void {
    $this->actingAs(budgetManager());
    $parent = BudgetPlan::factory()->create(['state' => Active::class]);
    $base = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0, 'short_name' => 'E1',
    ]);
    $amendment = BudgetPlan::create([
        'state' => Draft::class, 'fiscal_year_id' => $parent->fiscal_year_id, 'parent_plan_id' => $parent->id,
    ]);
    $added = $amendment->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 1, 'short_name' => 'E2',
        'value' => Money::EUR(9900),
    ]);
    $sub = planWithIncome(500);
    $sub->update(['fiscal_year_id' => $parent->fiscal_year_id]);

    $modal = Livewire::test(MountPlanModal::class, ['planId' => $parent->id, 'amendmentId' => $amendment->id])
        ->dispatch('mount-plan', itemId: $added->id);
    // the parent plan is never a candidate: once applied, the mount would reference its own plan
    expect(collect($modal->viewData('candidates'))->pluck('id'))->toContain($sub->id)->not->toContain($parent->id);

    $modal->set('referencedPlanId', $sub->id)->call('convertToMount')->assertDispatched('budget-item-mounted');
    expect($added->fresh()->referenced_plan_id)->toBe($sub->id);

    // the editor shows the mount like ⚡plan-edit: linked plan label and its rolled-up total
    Livewire::test('pages::budget-plan.amendment-edit', ['plan_id' => $parent->id, 'amendment_id' => $amendment->id])
        ->assertSee($sub->label())
        ->assertSee('500,00');

    Livewire::test(MountPlanModal::class, ['planId' => $parent->id, 'amendmentId' => $amendment->id])
        ->dispatch('mount-plan', itemId: $base->id)
        ->assertNotFound();
});
