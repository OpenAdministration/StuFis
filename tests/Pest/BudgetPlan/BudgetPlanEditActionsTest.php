<?php

use App\Livewire\BudgetPlan\DeleteSubtreeModal;
use App\Livewire\BudgetPlan\MoveItemModal;
use App\Livewire\BudgetPlan\RowMenu;
use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\Models\Legacy\Booking;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TaxBudget;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Draft;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;

uses(DatabaseTransactions::class);

function draftPlan(): BudgetPlan
{
    return BudgetPlan::create(['state' => Draft::class]);
}

/** Opens the editor on the expense tab: only the open tab's rows render, and the fixtures here are expenses. */
function editComponent(BudgetPlan $plan)
{
    return Livewire::withQueryParams(['tab' => 'out'])->test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id]);
}

/** The shared "…" menu, opened for $item the way a row's button does it: by dispatching row-menu. */
function rowMenu(BudgetPlan $plan, BudgetItem $item)
{
    return Livewire::test(RowMenu::class, ['planId' => $plan->id])->dispatch('row-menu', itemId: $item->id);
}

/**
 * Drive a subtree deletion the way the UI does: the row menu dispatches confirm-delete-item at
 * the modal component (OP#638), which owns the write; the editor only reloads afterwards.
 */
function deleteSubtree(BudgetPlan $plan, BudgetItem $item): void
{
    Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $item->id)
        ->call('deleteItem')
        ->assertHasNoErrors()
        ->assertDispatched('budget-subtree-deleted');
}

/**
 * A three-level expense branch next to a second root, for the subtree-deletion cases (OP#638):
 *
 *   A1   Veranstaltungen (group, 180 €)
 *     A1.1   Material   100 €
 *     A1.2   Technik    (group, 50 €)
 *       A1.2.1 Beamer    50 €
 *     A1.3   Catering    30 €
 *   A2   Sonstiges (group, 0 €)
 *
 * @return array{BudgetPlan, array<string, BudgetItem>}
 */
function draftPlanWithBranch(): array
{
    $plan = draftPlan();
    $root = fn (string $short, string $name, int $position, int $cents): BudgetItem => $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => $position,
        'short_name' => $short, 'name' => $name, 'value' => Money::EUR($cents),
    ]);
    $child = fn (BudgetItem $parent, bool $isGroup, string $short, string $name, int $position, int $cents): BudgetItem => $parent->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => $isGroup, 'budget_type' => BudgetType::EXPENSE,
        'position' => $position, 'short_name' => $short, 'name' => $name, 'value' => Money::EUR($cents),
    ]);

    $a1 = $root('A1', 'Veranstaltungen', 0, 18000);
    $a11 = $child($a1, false, 'A1.1', 'Material', 0, 10000);
    $a12 = $child($a1, true, 'A1.2', 'Technik', 1, 5000);
    $a121 = $child($a12, false, 'A1.2.1', 'Beamer', 0, 5000);
    $a13 = $child($a1, false, 'A1.3', 'Catering', 2, 3000);
    $a2 = $root('A2', 'Sonstiges', 1, 0);

    return [$plan, ['A1' => $a1, 'A1.1' => $a11, 'A1.2' => $a12, 'A1.2.1' => $a121, 'A1.3' => $a13, 'A2' => $a2]];
}

/** Books against a leaf, wiring the (zahlung_id, zahlung_type) FK via a throwaway konto transaction. */
function editActionsBookLeaf(BudgetItem $leaf): Booking
{
    $account = BankAccount::factory()->create();
    BankTransaction::factory()->create(['konto_id' => $account->id, 'id' => 1]);

    return Booking::create([
        'titel_id' => $leaf->id,
        'user_id' => user()->id,
        'kostenstelle' => 0,
        'zahlung_id' => 1,
        'zahlung_type' => $account->id,
        'beleg_id' => 0,
        'beleg_type' => '',
        'comment' => 'Buchung',
        'value' => '10',
        'canceled' => 0,
    ]);
}

it('only lets budget officers open the edit page', function (): void {
    $plan = draftPlan();

    $this->actingAs(user());
    editComponent($plan)->assertForbidden();

    $this->actingAs(budgetManager());
    editComponent($plan)->assertSuccessful();
});

it('adds a group of the requested budget type with an auto-numbered Titelnummer', function (): void {
    $this->actingAs(budgetManager());
    $plan = draftPlan();

    editComponent($plan)->call('addGroup', BudgetType::EXPENSE)->assertHasNoErrors();

    $root = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::EXPENSE)->first();

    expect($root)->not->toBeNull()
        ->and($root->budget_type)->toBe(BudgetType::EXPENSE)
        ->and($root->short_name)->toBe('A1')
        ->and($root->orderedChildren()->first()->short_name)->toBe('A1.1');
});

it('mirrors a root to the opposite side with zeroed values via copy inverse', function (): void {
    $this->actingAs(budgetManager());
    $plan = draftPlan();
    $lw = editComponent($plan);

    $lw->call('addGroup', BudgetType::EXPENSE);
    $expenseRoot = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::EXPENSE)->first();
    // a second child carrying a real value, to prove it gets zeroed on the mirror
    $lw->call('addBudget', $expenseRoot->id, 10.0)->assertHasNoErrors();

    $lw->call('copyInverse', $expenseRoot->id)->assertHasNoErrors();

    $incomeRoot = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::INCOME)->first();

    expect($incomeRoot)->not->toBeNull()
        ->and($incomeRoot->short_name)->toBe('E1')
        ->and((int) $incomeRoot->value->getAmount())->toBe(0)
        ->and($incomeRoot->orderedChildren()->count())->toBe($expenseRoot->orderedChildren()->count());

    // source kept its value; every mirrored child is zeroed
    expect($expenseRoot->orderedChildren()->where('value', '>', 0)->count())->toBeGreaterThan(0);
    $incomeRoot->orderedChildren->each(fn (BudgetItem $child) => expect((int) $child->value->getAmount())->toBe(0));
});

it('only mirrors root items (copy inverse is a no-op for children)', function (): void {
    $this->actingAs(budgetManager());
    $plan = draftPlan();
    $lw = editComponent($plan);

    $lw->call('addGroup', BudgetType::EXPENSE);
    $child = BudgetItem::where('budget_plan_id', $plan->id)->whereNotNull('parent_id')->first();

    $lw->call('copyInverse', $child->id)->assertHasNoErrors();

    expect(BudgetItem::where('budget_plan_id', $plan->id)->where('budget_type', BudgetType::INCOME)->count())->toBe(0);
});

it('duplicates an item (and its subtree) via copy', function (): void {
    $this->actingAs(budgetManager());
    $plan = draftPlan();
    $lw = editComponent($plan);

    $lw->call('addGroup', BudgetType::EXPENSE);
    $root = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::EXPENSE)->first();

    $rootsBefore = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::EXPENSE)->count();

    $lw->call('copyItem', $root->id)->assertHasNoErrors();

    expect(BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::EXPENSE)->count())->toBe($rootsBefore + 1);
});

it('deletes a group together with its whole subtree (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    $plan = draftPlan();
    $lw = editComponent($plan);

    $lw->call('addGroup', BudgetType::EXPENSE);
    $root = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::EXPENSE)->first();
    $leaf = $root->orderedChildren()->first();

    // the group still has a child — deleting it used to be refused, now it takes the branch
    deleteSubtree($plan, $root);

    expect(BudgetItem::find($root->id))->toBeNull()
        ->and(BudgetItem::find($leaf->id))->toBeNull();
});

it('keys every rendered row so morphdom drops a deleted branch instead of leaving blank rows (OP#638)', function (): void {
    // a caller's :wire:key on the anonymous row component was silently dropped, so rows rendered
    // unkeyed and the editor's re-render after a subtree delete could leave the branch's rows behind
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $lw = editComponent($plan);

    foreach ($items as $item) {
        expect($lw->html())->toContain('wire:key="budget-item-'.$item->id.'"');
    }

    deleteSubtree($plan, $items['A1']);
    $html = $lw->call('subtreeDeleted')->html();

    expect($html)->toContain('wire:key="budget-item-'.$items['A2']->id.'"');
    foreach (['A1', 'A1.1', 'A1.2', 'A1.2.1', 'A1.3'] as $short) {
        expect($html)->not->toContain('wire:key="budget-item-'.$items[$short]->id.'"');
    }
});

it('refuses to arm or delete an item that does not live on the edited plan (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$plan] = draftPlanWithBranch();
    [, $foreignItems] = draftPlanWithBranch();

    Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $foreignItems['A1']->id)
        ->assertNotFound();

    expect(BudgetItem::find($foreignItems['A1']->id))->not->toBeNull();
});

it('refuses the delete dialog to a non-officer and on a plan that is no longer editable (OP#638)', function (): void {
    [$plan, $items] = draftPlanWithBranch();

    $this->actingAs(user());
    Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $items['A1']->id)
        ->assertForbidden();

    $this->actingAs(budgetManager());
    $modal = Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $items['A1']->id);

    // the plan moved on while the dialog was open — the write re-checks
    $plan->update(['state' => Approved::class]);
    $modal->call('deleteItem')->assertForbidden();

    expect(BudgetItem::find($items['A1']->id))->not->toBeNull();
});

it('does not let the client retarget the dialog at another plan or item (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    $modal = Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id]);

    expect(fn () => $modal->set('itemId', $items['A1']->id))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn () => $modal->set('planId', $plan->id + 1))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('previews every title of the branch with count and summed plan value before deleting (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$plan] = draftPlanWithBranch();
    $a1 = BudgetItem::where('budget_plan_id', $plan->id)->where('short_name', 'A1')->sole();

    Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $a1->id)
        ->assertSee(trans_choice('budget-plan.edit.delete-modal.intro', 5, ['count' => 5]))
        // named and in tree order (pre-order, a parent before its children)
        ->assertSeeInOrder(['A1', 'Veranstaltungen', 'A1.1', 'Material', 'A1.2', 'Technik', 'A1.2.1', 'Beamer', 'A1.3', 'Catering'])
        // the leaves only: the groups' own values must not be counted on top
        ->assertSee(Money::EUR(18000)->format())
        ->assertDontSee('Sonstiges');

    // looking is not deleting
    expect(BudgetItem::where('budget_plan_id', $plan->id)->count())->toBe(6);
});

it('refuses to delete a branch holding a booking or a project post deep down, and names those titles (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    editActionsBookLeaf($items['A1.2.1']);
    Project::factory()->create()->posts()->create([
        'titel_id' => $items['A1.3']->id,
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(0),
        'name' => 'Posten',
        'bemerkung' => '',
    ]);

    Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $items['A1']->id)
        ->assertSee(__('budget-plan.edit.delete-modal.blocked-intro'))
        ->assertSee('Beamer')
        ->assertSee(trans_choice('budget-plan.edit.delete-modal.blocked-bookings', 1))
        ->assertSee('Catering')
        ->assertSee(trans_choice('budget-plan.edit.delete-modal.blocked-posts', 1))
        // only the blockers are listed, not the whole branch
        ->assertDontSee('Material')
        // and the server refuses even if the disabled button is bypassed
        ->call('deleteItem')
        ->assertNotDispatched('budget-subtree-deleted');

    expect(BudgetItem::where('budget_plan_id', $plan->id)->count())->toBe(6);
});

it('re-sums the parent chain and closes the position gap after deleting a sub-branch (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    deleteSubtree($plan, $items['A1.2']);

    expect(BudgetItem::find($items['A1.2']->id))->toBeNull()
        ->and(BudgetItem::find($items['A1.2.1']->id))->toBeNull()
        ->and($items['A1']->fresh()->value->getAmount())->toBe('13000')
        ->and($items['A1.1']->fresh()->position)->toBe(0)
        ->and($items['A1.3']->fresh()->position)->toBe(1);
});

it('rolls the branch deletion back when re-summing the ancestors fails (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $modal = Livewire::test(DeleteSubtreeModal::class, ['planId' => $plan->id])
        ->call('confirmDelete', $items['A1.2']->id);

    // the first write after the deletes is the position re-pack / ancestor re-sum
    BudgetItem::saving(static fn () => throw new RuntimeException('re-sum failed'));

    expect(fn () => $modal->call('deleteItem'))->toThrow(RuntimeException::class, 're-sum failed')
        ->and(BudgetItem::find($items['A1.2']->id))->not->toBeNull()
        ->and(BudgetItem::find($items['A1.2.1']->id))->not->toBeNull();
});

it('closes the root position gap after deleting a whole root branch (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    deleteSubtree($plan, $items['A1']);

    expect(BudgetItem::where('budget_plan_id', $plan->id)->pluck('id')->all())->toBe([$items['A2']->id])
        ->and($items['A2']->fresh()->position)->toBe(0);
});

it('enforces the max nesting depth server-side (add sub-group and convert-to-group)', function (): void {
    $this->actingAs(budgetManager());
    $plan = draftPlan();
    $lw = editComponent($plan);

    // root group (level 0), auto-gets a leaf child
    $lw->call('addGroup', BudgetType::EXPENSE)->assertHasNoErrors();
    $g0 = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')->firstOrFail();

    // nest groups down to the deepest allowed group level (MAX_DEPTH - 1 == 2)
    $lw->call('addSubGroup', $g0->id)->assertHasNoErrors();
    $g1 = $g0->children()->where('is_group', true)->firstOrFail();
    $lw->call('addSubGroup', $g1->id)->assertHasNoErrors();
    $g2 = $g1->children()->where('is_group', true)->firstOrFail();
    expect($g2->nestingDepth())->toBe(2);

    // a further sub-group would land at level 3 (> MAX_DEPTH - 1) -> refused
    $lw->call('addSubGroup', $g2->id)->assertHasNoErrors();
    expect($g2->children()->where('is_group', true)->count())->toBe(0);

    // a leaf under g2 sits at MAX_DEPTH (3): allowed, but too deep to become a group itself
    $lw->call('addBudget', $g2->id, 5.0)->assertHasNoErrors();
    $leaf = $g2->children()->where('is_group', false)->firstOrFail();
    expect($leaf->nestingDepth())->toBe(3)
        ->and($leaf->canBecomeGroup())->toBeFalse();

    // converting that deepest leaf would push its auto-added child past the max -> refused
    $lw->call('convertToGroup', $leaf->id)->assertHasNoErrors();
    expect(BudgetItem::find($leaf->id)->is_group)->toBeFalse();
});

it('derives bookability and wires the bookings relation per item kind', function (): void {
    $plan = draftPlan();
    $group = BudgetItem::factory()->create(['budget_plan_id' => $plan->id, 'is_group' => true]);
    $leaf = BudgetItem::factory()->create(['budget_plan_id' => $plan->id, 'is_group' => false]);
    $mount = BudgetItem::factory()->create(['budget_plan_id' => $plan->id, 'is_group' => false, 'referenced_plan_id' => $plan->id]);

    expect($leaf->isBookable())->toBeTrue()
        ->and($group->isBookable())->toBeFalse()
        ->and($mount->isBookable())->toBeFalse()
        // no bookings yet, and the relation is wired to the booking table by titel_id
        ->and($leaf->hasBookings())->toBeFalse()
        ->and($leaf->bookings()->getRelated())->toBeInstanceOf(Booking::class)
        ->and($leaf->bookings()->getForeignKeyName())->toBe('titel_id');
});

it('adds a plain budget line at root level (no group)', function (): void {
    $this->actingAs(budgetManager());
    $plan = draftPlan();
    $lw = editComponent($plan);

    $lw->call('addRootBudget', BudgetType::EXPENSE)->assertHasNoErrors();

    $root = BudgetItem::where('budget_plan_id', $plan->id)->whereNull('parent_id')
        ->where('budget_type', BudgetType::EXPENSE)->sole();

    expect($root->is_group)->toBeFalse()
        ->and($root->parent_id)->toBeNull()
        ->and($root->short_name)->not->toBeNull();
});

it('deletes a tax budget along with its tax_budget row (no FK violation)', function (): void {
    Setting::set('tax.active', true);
    $this->actingAs(budgetManager());
    $plan = draftPlan();
    $lw = editComponent($plan);

    $lw->call('addTaxBudgets')->assertHasNoErrors();

    $taxItem = BudgetItem::where('budget_plan_id', $plan->id)
        ->where('short_name', 'A.99.1')->firstOrFail();
    expect(TaxBudget::where('budget_id', $taxItem->id)->exists())->toBeTrue();

    // deleting the tax budget used to fail on the tax_budget.budget_id FK
    deleteSubtree($plan, $taxItem);

    expect(BudgetItem::find($taxItem->id))->toBeNull()
        ->and(TaxBudget::where('budget_id', $taxItem->id)->exists())->toBeFalse();
});

it('adds VAT tax budgets via the action when the tax feature is active', function (): void {
    Setting::set('tax.active', true);
    $this->actingAs(budgetManager());
    $plan = draftPlan();

    editComponent($plan)->call('addTaxBudgets')->assertHasNoErrors();

    expect(BudgetItem::where('budget_plan_id', $plan->id)->where('short_name', 'A.99')->where('is_group', true)->exists())->toBeTrue()
        ->and(TaxBudget::forPlan($plan->id)->count())->toBe(2);
});

it('the tax action is a no-op when the tax feature is inactive', function (): void {
    Setting::set('tax.active', false);
    $this->actingAs(budgetManager());
    $plan = draftPlan();

    editComponent($plan)->call('addTaxBudgets')->assertHasNoErrors();

    expect(TaxBudget::forPlan($plan->id)->count())->toBe(0);
});

it('moves an item one position by sibling index and rewrites only the rows that moved (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    editComponent($plan)->call('sort', $items['A1.1']->id, 1)->assertHasNoErrors();

    expect($items['A1.2']->fresh()->position)->toBe(0)
        ->and($items['A1.1']->fresh()->position)->toBe(1)
        ->and($items['A1.3']->fresh()->position)->toBe(2);
});

it('refuses a sort target outside the sibling list instead of writing it (OP#644)', function (string $short, int $index): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    editComponent($plan)->call('sort', $items[$short]->id, $index)->assertHasNoErrors();

    expect(collect($items)->map(fn (BudgetItem $item): int => $item->fresh()->position)->all())
        ->toBe(['A1' => 0, 'A1.1' => 0, 'A1.2' => 1, 'A1.2.1' => 0, 'A1.3' => 2, 'A2' => 1]);
})->with([
    'above the first title' => ['A1.1', -1],
    'below the last title' => ['A1.3', 3],
    'below the last root' => ['A2', 2],
]);

it('keeps the order when positions do not start at 0, so the first item can move down (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    // the editor's own addItem() numbers a new group's children from 1
    foreach (['A1.1' => 1, 'A1.2' => 2, 'A1.3' => 3] as $short => $position) {
        $items[$short]->update(['position' => $position]);
    }

    editComponent($plan)->call('sort', $items['A1.1']->id, 1)->assertHasNoErrors();

    expect($items['A1.2']->fresh()->position)->toBe(1)
        ->and($items['A1.1']->fresh()->position)->toBe(2)
        ->and($items['A1.3']->fresh()->position)->toBe(3);
});

it('reorders roots within their own plan and budget side only (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    [, $otherItems] = draftPlanWithBranch();
    $income = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::INCOME, 'position' => 0,
        'short_name' => 'E1', 'name' => 'Einnahmen', 'value' => Money::EUR(0),
    ]);

    editComponent($plan)->call('sort', $items['A2']->id, 0)->assertHasNoErrors();

    expect($items['A2']->fresh()->position)->toBe(0)
        ->and($items['A1']->fresh()->position)->toBe(1)
        ->and($income->fresh()->position)->toBe(0)
        ->and($otherItems['A1']->fresh()->position)->toBe(0)
        ->and($otherItems['A2']->fresh()->position)->toBe(1);
});

it('refuses to sort an item of another plan (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$plan] = draftPlanWithBranch();
    [, $otherItems] = draftPlanWithBranch();

    editComponent($plan)->call('sort', $otherItems['A2']->id, 0)->assertNotFound();
    expect($otherItems['A2']->fresh()->position)->toBe(1);
});

it('disables the up/down menu entries at the ends of a sibling list, with a tooltip (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $sort = fn (string $short, int $index): string => "\$parent.sort({$items[$short]->id}, {$index})";

    rowMenu($plan, $items['A1.1'])
        ->assertSee(__('budget-plan.edit.move-up-not-possible_tooltip'))
        ->assertDontSeeHtml($sort('A1.1', -1))
        ->assertSeeHtml($sort('A1.1', 1));
    rowMenu($plan, $items['A1.2'])
        ->assertDontSee(__('budget-plan.edit.move-up-not-possible_tooltip'))
        ->assertDontSee(__('budget-plan.edit.move-down-not-possible_tooltip'))
        ->assertSeeHtml($sort('A1.2', 0))
        ->assertSeeHtml($sort('A1.2', 2));
    rowMenu($plan, $items['A1.3'])
        ->assertSee(__('budget-plan.edit.move-down-not-possible_tooltip'))
        ->assertSeeHtml($sort('A1.3', 1))
        ->assertDontSeeHtml($sort('A1.3', 3));
    rowMenu($plan, $items['A1.2.1'])
        ->assertDontSeeHtml("sort({$items['A1.2.1']->id}, ");
    rowMenu($plan, $items['A1'])
        ->assertSeeHtml($sort('A1', 1));
    rowMenu($plan, $items['A2'])
        ->assertDontSeeHtml($sort('A2', 2));
});

it('moves by the rendered order when sibling positions are duplicated (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    foreach (['A1.1', 'A1.2', 'A1.3'] as $short) {
        $items[$short]->update(['position' => 0]);
    }

    // ties render by id, so the list reads A1.1, A1.2, A1.3 and index 2 is A1.3
    rowMenu($plan, $items['A1.3'])
        ->assertSeeHtml("\$parent.sort({$items['A1.3']->id}, 1)");
    editComponent($plan)
        ->call('sort', $items['A1.3']->id, 0)
        ->assertHasNoErrors();

    expect([$items['A1.3']->fresh()->position, $items['A1.1']->fresh()->position, $items['A1.2']->fresh()->position])
        ->toBe([0, 1, 2]);
});

/** Drive a move the way the UI does: the row menu dispatches move-item at the picker component (OP#637). */
function moveItem(BudgetPlan $plan, BudgetItem $item, BudgetItem|string $target)
{
    return Livewire::test(MoveItemModal::class, ['planId' => $plan->id])
        ->dispatch('move-item', itemId: $item->id)
        ->set('target', $target instanceof BudgetItem ? (string) $target->id : $target)
        ->call('moveItem');
}

it('moves a title under another group, re-packing both sibling lists and re-summing both chains (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    moveItem($plan, $items['A1.1'], $items['A2'])
        ->assertHasNoErrors()
        ->assertDispatched('budget-item-moved')
        ->assertSet('itemId', null);

    $moved = $items['A1.1']->fresh();
    expect($moved->parent_id)->toBe($items['A2']->id)
        ->and($moved->position)->toBe(0)
        ->and($moved->short_name)->toBe('A1.1')
        ->and($items['A1.2']->fresh()->position)->toBe(0)
        ->and($items['A1.3']->fresh()->position)->toBe(1)
        ->and($items['A1']->fresh()->value)->toEqual(Money::EUR(8000))
        ->and($items['A2']->fresh()->value)->toEqual(Money::EUR(10000));
});

it('moves a group with its subtree to the top level, appended after the roots of its side (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    moveItem($plan, $items['A1.2'], 'root')->assertHasNoErrors();

    $moved = $items['A1.2']->fresh();
    expect($moved->parent_id)->toBeNull()
        ->and($moved->position)->toBe(2)
        ->and($items['A1.2.1']->fresh()->parent_id)->toBe($moved->id)
        ->and($items['A1.3']->fresh()->position)->toBe(1)
        ->and($items['A1']->fresh()->value)->toEqual(Money::EUR(13000));
});

it('moves a group deeper into a sibling group and keeps the shared ancestor sum right (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    moveItem($plan, $items['A1.3'], $items['A1.2'])->assertHasNoErrors();

    expect($items['A1.3']->fresh()->parent_id)->toBe($items['A1.2']->id)
        ->and($items['A1.3']->fresh()->position)->toBe(1)
        ->and($items['A1.2']->fresh()->value)->toEqual(Money::EUR(8000))
        ->and($items['A1']->fresh()->value)->toEqual(Money::EUR(18000));
});

it('refuses invalid move targets server-side and leaves the tree untouched (OP#637)', function (string $short, string $target, string $message): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $items['E1'] = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::INCOME, 'position' => 0,
        'short_name' => 'E1', 'name' => 'Einnahmen', 'value' => Money::EUR(0),
    ]);
    $before = collect($items)->map(fn (BudgetItem $item): array => [$item->fresh()->parent_id, $item->fresh()->position])->all();

    moveItem($plan, $items[$short], $target === 'root' ? 'root' : $items[$target])
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === __($message))
        ->assertNotDispatched('budget-item-moved');

    expect(collect($items)->map(fn (BudgetItem $item): array => [$item->fresh()->parent_id, $item->fresh()->position])->all())
        ->toBe($before);
})->with([
    'into a plain title' => ['A1.3', 'A1.1', 'budget-plan.edit.move-not-a-group'],
    'into itself' => ['A1', 'A1', 'budget-plan.edit.move-into-own-subtree'],
    'into its own subtree' => ['A1', 'A1.2', 'budget-plan.edit.move-into-own-subtree'],
    'across to the income side' => ['A2', 'E1', 'budget-plan.edit.move-other-side'],
    'to where it already is' => ['A1.1', 'A1', 'budget-plan.edit.move-unchanged'],
    'a root to the top level' => ['A2', 'root', 'budget-plan.edit.move-unchanged'],
]);

it('refuses a move that would push the subtree past the max nesting depth (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    // A1 › A1.2 › A1.2.2 (group at depth 2, the deepest a group may sit)
    $deep = $items['A1.2']->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => true, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2.2', 'name' => 'Tief', 'value' => Money::EUR(0),
    ]);

    // A2 is a group, so it needs a level for its own children: at depth 3 that would be a fourth
    moveItem($plan, $items['A2'], $deep)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === __('budget-plan.edit.move-max-depth'))
        ->assertNotDispatched('budget-item-moved');
    expect($items['A2']->fresh()->parent_id)->toBeNull();

    // a plain title fits at depth 3
    moveItem($plan, $items['A1.1'], $deep)->assertHasNoErrors();
    expect($items['A1.1']->fresh()->parent_id)->toBe($deep->id);
});

it('moves a mount like any other title, keeping its reference (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $mount = $items['A1']->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 3, 'short_name' => 'A1.4', 'referenced_plan_id' => draftPlan()->id,
    ]);

    moveItem($plan, $mount, $items['A2'])->assertHasNoErrors()->assertDispatched('budget-item-moved');

    expect($mount->fresh()->parent_id)->toBe($items['A2']->id)
        ->and($mount->fresh()->isMount())->toBeTrue();
});

it('re-checks at write time that the plan is still editable (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $picker = Livewire::test(MoveItemModal::class, ['planId' => $plan->id])
        ->dispatch('move-item', itemId: $items['A1.1']->id)
        ->set('target', (string) $items['A2']->id);

    $plan->update(['state' => Approved::class]);

    $picker->call('moveItem')->assertForbidden();
    expect($items['A1.1']->fresh()->parent_id)->toBe($items['A1']->id);
});

it('offers the top level and the fitting groups of the item\'s side in tree order (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::INCOME, 'position' => 0,
        'short_name' => 'E1', 'name' => 'Einnahmen', 'value' => Money::EUR(0),
    ]);

    $candidates = Livewire::test(MoveItemModal::class, ['planId' => $plan->id])
        ->dispatch('move-item', itemId: $items['A1.1']->id)
        ->viewData('candidates');
    expect($candidates)->toBe([
        ['id' => 'root', 'label' => __('budget-plan.edit.move-to-root'), 'depth' => 0, 'disabled' => false],
        ['id' => $items['A1']->id, 'label' => 'A1 Veranstaltungen', 'depth' => 0, 'disabled' => true],
        ['id' => $items['A1.2']->id, 'label' => 'A1.2 Technik', 'depth' => 1, 'disabled' => false],
        ['id' => $items['A2']->id, 'label' => 'A2 Sonstiges', 'depth' => 0, 'disabled' => false],
    ]);

    // a group leaves out its own subtree, and the top level when it already is a root
    $candidates = Livewire::test(MoveItemModal::class, ['planId' => $plan->id])
        ->dispatch('move-item', itemId: $items['A1']->id)
        ->viewData('candidates');
    expect(array_column($candidates, 'id'))->toBe([$items['A2']->id]);
});

it('groups the row menu into Umwandeln, Verschieben, Kopieren and Löschen (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    $menu = rowMenu($plan, $items['A1.1'])
        ->assertSeeHtml("\$dispatch('move-item', { itemId: {$items['A1.1']->id} })");

    // checked on html(): after a dispatch the assertions read the JSON response, where "…" is escaped
    $labels = array_map(fn (string $key): string => preg_quote(e(__("budget-plan.edit.{$key}")), '/'),
        ['transform', 'move', 'move-up', 'move-down', 'move-to', 'copy', 'duplicate', 'copy-inverse', 'delete']);
    expect($menu->html())->toMatch('/'.implode('.*?', $labels).'/s');
});

it('refuses to arm the move picker for an item of another plan, a non-officer or a plan no longer editable (OP#637)', function (): void {
    [$plan, $items] = draftPlanWithBranch();
    [, $otherItems] = draftPlanWithBranch();
    $picker = fn () => Livewire::test(MoveItemModal::class, ['planId' => $plan->id]);

    $this->actingAs(budgetManager());
    $picker()->dispatch('move-item', itemId: $otherItems['A1.1']->id)->assertNotFound();

    $this->actingAs(user());
    $picker()->dispatch('move-item', itemId: $items['A1.1']->id)->assertForbidden();

    $this->actingAs(budgetManager());
    $plan->update(['state' => Approved::class]);
    $picker()->dispatch('move-item', itemId: $items['A1.1']->id)->assertForbidden();
});

it('renders the skeleton until armed and does not let the client retarget the item (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    Livewire::test(MoveItemModal::class, ['planId' => $plan->id])
        ->assertViewHas('candidates', null)
        ->dispatch('move-item', itemId: $items['A1.1']->id)
        ->assertViewHas('candidates', fn (array $candidates): bool => $candidates !== [])
        ->call('disarm')
        ->assertViewHas('candidates', null);

    expect(fn () => Livewire::test(MoveItemModal::class, ['planId' => $plan->id])->set('itemId', $items['A1.1']->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('reloads the editor tree when the picker reports a move (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $editor = editComponent($plan);

    moveItem($plan, $items['A1.1'], $items['A2'])->assertDispatched('budget-item-moved');

    expect($editor->dispatch('budget-item-moved')->get('items')[$items['A2']->id]->value)->toEqual(Money::EUR(10000));
});

it('disables the groups too deep for the subtree in the picker (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    // A1 › A1.2 › A1.2.2 (group at depth 2, the deepest a group may sit)
    $deep = $items['A1.2']->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => true, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2.2', 'name' => 'Tief', 'value' => Money::EUR(0),
    ]);
    $disabledFor = fn (BudgetItem $item): array => collect(Livewire::test(MoveItemModal::class, ['planId' => $plan->id])
        ->dispatch('move-item', itemId: $item->id)
        ->viewData('candidates'))->pluck('disabled', 'id')->all();

    // A2 is a group and needs a level for its children, which A1.2.2 has no room for
    expect($disabledFor($items['A2'])[$deep->id])->toBeTrue()
        ->and($disabledFor($items['A2'])[$items['A1.2']->id])->toBeFalse()
        // a plain title fits below it
        ->and($disabledFor($items['A1.3'])[$deep->id])->toBeFalse();
});

it('re-sums a group that the move left empty to zero (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    moveItem($plan, $items['A1.2.1'], $items['A2'])->assertHasNoErrors();

    expect($items['A1.2']->fresh()->value)->toEqual(Money::EUR(0))
        ->and($items['A1']->fresh()->value)->toEqual(Money::EUR(13000))
        ->and($items['A2']->fresh()->value)->toEqual(Money::EUR(5000));
});

it('moves an income title to the top level, numbered among the income roots only (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();
    $income = fn (array $attributes): BudgetItem => $plan->budgetItems()->create([
        'budget_type' => BudgetType::INCOME, 'is_group' => false, 'name' => 'Einnahmen', 'value' => Money::EUR(0), ...$attributes,
    ]);
    $e1 = $income(['is_group' => true, 'position' => 0, 'short_name' => 'E1', 'value' => Money::EUR(4000)]);
    $e2 = $income(['is_group' => true, 'position' => 1, 'short_name' => 'E2']);
    $e11 = $income(['parent_id' => $e1->id, 'position' => 0, 'short_name' => 'E1.1', 'value' => Money::EUR(4000)]);

    moveItem($plan, $e11, 'root')->assertHasNoErrors();

    expect($e11->fresh()->parent_id)->toBeNull()
        ->and($e11->fresh()->position)->toBe(2)
        ->and([$e1->fresh()->position, $e2->fresh()->position])->toBe([0, 1])
        ->and([$items['A1']->fresh()->position, $items['A2']->fresh()->position])->toBe([0, 1])
        ->and($e1->fresh()->value)->toEqual(Money::EUR(0));
});

it('renders the row menu once instead of per row: a row only dispatches row-menu', function (): void {
    $this->actingAs(budgetManager());
    [$plan, $items] = draftPlanWithBranch();

    $html = editComponent($plan)->html();

    foreach ($items as $item) {
        expect($html)->toContain("\$dispatch('row-menu', { itemId: {$item->id} })");
    }
    // the editor itself carries no menu entries; the shared component starts disarmed
    expect($html)->not->toContain(__('budget-plan.edit.duplicate'));
    Livewire::test(RowMenu::class, ['planId' => $plan->id])
        ->assertSeeHtml('data-row-menu-skeleton')
        ->assertDontSee(__('budget-plan.edit.duplicate'));
});

it('refuses to arm the row menu for an item of another plan, a non-officer or a plan no longer editable', function (): void {
    [$plan, $items] = draftPlanWithBranch();
    [, $otherItems] = draftPlanWithBranch();
    $menu = fn () => Livewire::test(RowMenu::class, ['planId' => $plan->id]);

    $this->actingAs(budgetManager());
    $menu()->dispatch('row-menu', itemId: $otherItems['A1.1']->id)->assertNotFound();

    $this->actingAs(user());
    $menu()->dispatch('row-menu', itemId: $items['A1.1']->id)->assertForbidden();

    $this->actingAs(budgetManager());
    $plan->update(['state' => Approved::class]);
    $menu()->dispatch('row-menu', itemId: $items['A1.1']->id)->assertForbidden();
});
