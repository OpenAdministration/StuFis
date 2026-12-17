<?php

use App\Livewire\BudgetPlan\ChangeStateModal;
use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\Setting;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Completed;
use App\States\BudgetPlan\Draft;
use App\States\BudgetPlan\Resolved;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

function planWithItems(): BudgetPlan
{
    $plan = BudgetPlan::create(['state' => Draft::class]);
    $group = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::INCOME, 'position' => 0,
        'short_name' => 'E1', 'name' => 'Einnahmen', 'value' => Money::EUR(100, true),
    ]);
    $group->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => false, 'budget_type' => BudgetType::INCOME,
        'position' => 0, 'short_name' => 'E1.1', 'name' => 'Beiträge', 'value' => Money::EUR(100, true),
    ]);

    return $plan;
}

it('renders the read-only view with real totals and item rows', function (): void {
    $this->actingAs(user());
    $plan = planWithItems();

    $this->get(route('budget-plan.view', $plan->id))
        ->assertOk()
        ->assertSee(__('budget-plan.view.summary.income'))
        ->assertSee(__('budget-plan.view.col.planned'))
        ->assertDontSee('budget-plan.view.')
        ->assertSee('E1.1')
        ->assertSee('100,00 €')
        ->assertDontSee('Avg. Open Rate')
        ->assertDontSee('Semesterbeiträge');
});

it('renders the collapse wiring: toggle on group rows and x-show on every row', function (): void {
    $this->actingAs(user());
    $plan = planWithItems();

    $group = $plan->budgetItems()->whereIsGroup(true)->firstOrFail();

    $html = $this->get(route('budget-plan.view', $plan->id))
        ->assertOk()
        ->assertSee('budget-collapse-'.$plan->id.'-in', false) // per-plan, per-tab persist key
        ->assertSee('isHidden(', false)                        // rows react to collapsed ancestors
        ->content();

    // the group row carries the click-to-toggle and its own id
    expect($html)->toContain('toggle('.$group->id.')');

    // the collapse-all / expand-all toolbar is wired to the shared Alpine scope
    expect($html)->toContain('collapseAll()')
        ->and($html)->toContain('expandAll()');
});

/**
 * The tree search filters the already-rendered rows client-side (budgetCollapse in ⚡plan-view),
 * so what the server has to get right is the wiring: a search box bound into the tree's Alpine
 * scope, and every row carrying the id plus haystack the filter indexes at init.
 */
it('renders the tree search wiring: a bound input, a per-row haystack and a no-results row', function (): void {
    $this->actingAs(user());
    $plan = planWithItems();

    $leaf = $plan->budgetItems()->whereIsGroup(false)->firstOrFail();

    $html = $this->get(route('budget-plan.view', $plan->id))
        ->assertOk()
        ->assertSee(__('budget-plan.view.search-placeholder'))
        ->assertDontSee('budget-plan.view.search') // key resolved, not leaked
        ->content();

    // the input writes into the same Alpine scope the rows read from
    expect($html)->toContain('x-model="search"')
        ->and($html)->toContain('noMatches()');

    // every row is indexable: its own id, its ancestors, and the text to match against
    expect($html)->toContain('data-item-id="'.$leaf->id.'"')
        ->and($html)->toContain('data-search="E1.1 Beiträge"');
});

it('derives ancestor group ids from the adjacency-list path', function (): void {
    $plan = planWithItems();
    $leaf = $plan->budgetItemsTree(BudgetType::INCOME)->firstWhere('is_group', false);
    $group = $plan->budgetItemsTree(BudgetType::INCOME)->firstWhere('is_group', true);

    expect($leaf->ancestorIds())->toBe([$group->id])
        ->and($group->ancestorIds())->toBe([]); // root group has no ancestors
});

it('lets an admin delete the whole plan (with its items)', function (): void {
    $this->actingAs(adminUser());
    $plan = planWithItems();

    Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])
        ->call('deletePlan')
        ->assertHasNoErrors()
        ->assertRedirect(route('budget-plan.index'));

    expect(BudgetPlan::find($plan->id))->toBeNull()
        ->and(BudgetItem::where('budget_plan_id', $plan->id)->count())->toBe(0);
});

it('confirms the plan deletion through a flux modal instead of a native window.confirm', function (): void {
    $this->actingAs(adminUser());
    $plan = planWithItems();

    $html = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])->html();

    expect($html)->not->toContain('wire:confirm')
        ->and($html)->toContain('delete-plan-modal')
        ->and($html)->toContain(__('budget-plan.view.delete-modal.confirm'));
});

it('forbids a user without the budget-officer role from deleting the plan', function (): void {
    $this->actingAs(user()); // neither budget-officer nor admin
    $plan = planWithItems();

    Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])
        ->call('deletePlan')
        ->assertForbidden();

    expect(BudgetPlan::find($plan->id))->not->toBeNull();
});

it('lets a budget officer advance the plan state along an allowed transition', function (): void {
    $this->actingAs(budgetManager()); // budget-officer
    $plan = planWithItems(); // starts as draft

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', 'resolved')
        ->call('changeState')
        ->assertHasNoErrors();

    expect(BudgetPlan::find($plan->id)->state)->toBeInstanceOf(Resolved::class);
});

it('forbids a non-officer from changing the state', function (): void {
    $this->actingAs(user()); // not a budget officer
    $plan = planWithItems();

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', 'resolved')
        ->call('changeState')
        ->assertForbidden();

    expect(BudgetPlan::find($plan->id)->state)->toBeInstanceOf(Draft::class);
});

it('forbids an illegal transition (draft straight to completed)', function (): void {
    $this->actingAs(budgetManager());
    $plan = planWithItems(); // draft

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', 'completed')
        ->call('changeState')
        ->assertForbidden();

    expect(BudgetPlan::find($plan->id)->state)->toBeInstanceOf(Draft::class);
});

/**
 * F8 (OP#581): a normal plan's "Bearbeiten" must grey out from Approved onward — Approved is the
 * point past which the plan is meant to be a stable, agreed-upon document (Active/Completed only
 * ever come after Approved). Draft/Resolved stay editable. Server-side guard mirrors the button.
 */
it('renders "Bearbeiten" enabled in Draft/Resolved and disabled-with-tooltip from Approved onward', function (string $stateClass, bool $expectEditable): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => $stateClass]);

    $html = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])->html();

    $editHref = 'href="'.route('budget-plan.edit', $plan->id).'"';
    if ($expectEditable) {
        expect($html)->toContain($editHref);
    } else {
        expect($html)->not->toContain($editHref)
            ->and($html)->toContain(__('budget-plan.view.edit-not-possible', ['state' => $plan->state->label()]));
    }
})->with([
    'draft' => [Draft::class, true],
    'resolved' => [Resolved::class, true],
    'approved' => [Approved::class, false],
    'active' => [Active::class, false],
    'completed' => [Completed::class, false],
]);

it('does not render a print action (not yet implemented)', function (): void {
    $this->actingAs(user());
    $plan = planWithItems();

    $html = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])->html();

    expect($html)->not->toContain('icon="printer"');
});

it('shows the DATEV export action only when the setting is enabled and the user may download it', function (bool $datevEnabled, string $actingAsUser, bool $expectVisible): void {
    Setting::set('datev', $datevEnabled);
    $this->actingAs($actingAsUser());
    $plan = planWithItems();

    $html = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])->html();

    if ($expectVisible) {
        expect($html)->toContain(__('budget-plan.view.export.datev'));
    } else {
        expect($html)->not->toContain(__('budget-plan.view.export.datev'));
    }
})->with([
    'enabled + finance user' => [true, 'budgetManager', true],
    'enabled + regular user' => [true, 'user', false],
    'disabled + finance user' => [false, 'budgetManager', false],
]);

it('opens ⚡plan-edit once Approved only on the Saldo tab, with the plan itself frozen (OP#652)', function (): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => Approved::class]);

    // even when the link asks for another tab
    Livewire::withQueryParams(['tab' => 'in'])
        ->test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertNoRedirect()
        ->assertSet('editable', false)
        ->assertSet('tab', 'balance')
        ->assertSee(__('budget-plan.edit.options-only', ['state' => $plan->state->label()]))
        ->assertSee(__('budget-plan.edit.back-to-plan'))
        ->assertDontSee(__('budget-plan.edit.save'));
});

it('still allows ⚡plan-edit access while Draft or Resolved', function (string $stateClass): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => $stateClass]);

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertOk();
})->with([Draft::class, Resolved::class]);

it('hosts the state-change dialog as its own component and re-renders with the new state once it reports a change', function (): void {
    $this->actingAs(budgetManager());
    $plan = planWithItems(); // draft

    $page = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])
        ->assertSeeLivewire(ChangeStateModal::class)
        ->assertViewHas('plan', fn (BudgetPlan $shown): bool => $shown->state instanceof Draft);

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', 'resolved')
        ->call('changeState')
        ->assertHasNoErrors()
        ->assertDispatched('budget-plan-state-changed');

    $page->dispatch('budget-plan-state-changed')
        ->assertViewHas('plan', fn (BudgetPlan $shown): bool => $shown->state instanceof Resolved);
});
