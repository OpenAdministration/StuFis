<?php

use App\Livewire\BudgetPlan\DeleteSubtreeModal;
use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\States\BudgetPlan\Draft;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

function createEmptyPlan(): BudgetPlan
{
    return BudgetPlan::create(['state' => Draft::class]);
}

it('renders and can add groups and items, save metadata, and prevent deleting non-empty groups', function (): void {
    $this->actingAs(budgetManager());

    $plan = createEmptyPlan();

    // start component
    $lw = Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id]);
    $lw->assertSuccessful();

    // add income group -> should add group and one child budget automatically
    $lw->call('addGroup', BudgetType::INCOME)
        ->assertHasNoErrors();

    $incomeRoot = BudgetItem::where('budget_plan_id', $plan->id)
        ->whereNull('parent_id')
        ->where('budget_type', BudgetType::INCOME)
        ->first();
    expect($incomeRoot)->not->toBeNull();
    expect($incomeRoot->is_group)->toBeTrue();
    expect($incomeRoot->children()->count())->toBe(1);

    // add extra budget line to income group with specific value
    $lw->call('addBudget', $incomeRoot->id, 12.34)
        ->assertHasNoErrors();
    $child = $incomeRoot->children()->orderByDesc('id')->first();
    expect($child->is_group)->toBeFalse();
    // MoneyDecimalCast stores cents, so ensure amount matches (getAmount() returns a string)
    expect((int) $child->value->getAmount())->toBe(1234);

    // set meta data and save -> redirects to view route
    $fy = FiscalYear::factory()->create();
    $lw->set('organization', 'Test Org')
        ->set('fiscal_year_id', $fy->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('budget-plan.view', $plan->id));

    $plan->refresh();
    expect($plan->organization)->toBe('Test Org');
    expect($plan->fiscal_year_id)->toBe($fy->id);

    // deleting a non-empty group now takes its subtree with it (OP#638), through the modal
    // component that owns the write
    Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $incomeRoot->id)
        ->call('deleteItem')
        ->assertHasNoErrors();
    expect(BudgetItem::find($incomeRoot->id))->toBeNull();
});

it('refuses a Titelnummer already used in the same plan (OP#584)', function (): void {
    $this->actingAs(budgetManager());
    $plan = createEmptyPlan();
    foreach (['A1', 'A2'] as $position => $shortName) {
        $plan->budgetItems()->create([
            'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => $position,
            'short_name' => $shortName, 'name' => 'Titel '.$shortName, 'value' => Money::EUR(0),
        ]);
    }
    $second = $plan->budgetItems()->where('short_name', 'A2')->first();

    $lw = Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->set("items.{$second->id}.short_name", 'A1')
        ->assertHasErrors("items.{$second->id}.short_name");
    expect($second->fresh()->short_name)->toBe('A2');

    $lw->set("items.{$second->id}.short_name", 'A3')
        ->assertHasNoErrors();

    expect($second->fresh()->short_name)->toBe('A3');
});

it('does not count a Titelnummer used in another plan as taken', function (): void {
    $this->actingAs(budgetManager());
    $other = createEmptyPlan();
    $other->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Anderer Plan', 'value' => Money::EUR(0),
    ]);
    $plan = createEmptyPlan();
    $item = $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A2', 'name' => 'Titel', 'value' => Money::EUR(0),
    ]);

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->set("items.{$item->id}.short_name", 'A1')
        ->assertHasNoErrors();

    expect($item->fresh()->short_name)->toBe('A1');
});

it('renders only the titles of the open tab', function (): void {
    $this->actingAs(budgetManager());
    $plan = createEmptyPlan();
    $income = $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0,
        'short_name' => 'E1', 'name' => 'Einnahme', 'value' => Money::EUR(0),
    ]);
    $expense = $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Ausgabe', 'value' => Money::EUR(0),
    ]);

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertSeeHtml("budget-item-{$income->id}")
        ->assertDontSeeHtml("budget-item-{$expense->id}")
        ->set('tab', 'out')
        ->assertSeeHtml("budget-item-{$expense->id}")
        ->assertDontSeeHtml("budget-item-{$income->id}");
});

/** An expense group A1 with the leaves A1.1 (10 €) and A1.2 (20 €). */
function sumsPlan(): array
{
    $plan = createEmptyPlan();
    $group = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Gruppe', 'value' => Money::EUR(3000),
    ]);
    $leaves = [];
    foreach ([1000, 2000] as $position => $cents) {
        $leaves[] = $plan->budgetItems()->create([
            'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => $position, 'parent_id' => $group->id,
            'short_name' => 'A1.'.($position + 1), 'name' => 'Titel', 'value' => Money::EUR($cents),
        ]);
    }

    return [$plan, $group, ...$leaves];
}

it('updates the bound sums and totals for a typed-in value without re-rendering the tree', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $group, $first] = sumsPlan();

    $lw = Livewire::withQueryParams(['tab' => 'out'])->test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertSet("sums.{$group->id}", Money::EUR(3000)->format())
        ->assertSeeHtml('wire:model="sums.'.$group->id.'"')
        ->assertSeeHtml('wire:text="totals.out"');

    $lw->set("items.{$first->id}.value", '15,00');

    // no html effect: the response carries only the new state the fields and badges are bound to
    expect($lw->effects)->not->toHaveKey('html')
        ->and($first->fresh()->value->getAmount())->toBe('1500')
        ->and($group->fresh()->value->getAmount())->toBe('3500');
    $lw->assertSet("sums.{$group->id}", Money::EUR(3500)->format())
        ->assertSet('totals.out', Money::EUR(3500)->format())
        ->assertSet('totals.negative', true);
});

it('skips the re-render for a renamed title', function (): void {
    $this->actingAs(budgetManager());
    [$plan, , $first] = sumsPlan();

    $lw = Livewire::withQueryParams(['tab' => 'out'])->test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->set("items.{$first->id}.name", 'Umbenannt');

    expect($lw->effects)->not->toHaveKey('html')
        ->and($first->fresh()->name)->toBe('Umbenannt');
});

it('re-renders once a corrected Titelnummer clears its error', function (): void {
    $this->actingAs(budgetManager());
    [$plan, , $first, $second] = sumsPlan();

    $lw = Livewire::withQueryParams(['tab' => 'out'])->test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->set("items.{$second->id}.short_name", 'A1.1')
        ->assertHasErrors("items.{$second->id}.short_name");

    $lw->set("items.{$second->id}.short_name", 'A1.3')
        ->assertHasNoErrors();

    // the error message only disappears from the page with a render
    expect($lw->effects)->toHaveKey('html')
        ->and($second->fresh()->short_name)->toBe('A1.3');
});
