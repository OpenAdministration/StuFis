<?php

use App\Livewire\BudgetPlan\DeleteSubtreeModal;
use App\Models\BudgetItem;
use App\Models\BudgetItemChange;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemChangeAction;
use App\Models\Enums\BudgetType;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\Models\Legacy\Booking;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Draft;
use App\States\BudgetPlan\Resolved;
use App\Support\Budget\AmendmentApplier;
use Cknow\Money\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;

/**
 * The ⚡amendment-edit change-set editor: every edit against a base (parent-plan) item is
 * recorded as a `budget_item_change` row instead of writing the live budget_item, while an
 * amendment's own additions are written to directly (same as a normal draft plan). Mirrors the
 * area-C cases of the OP#581 test plan.
 */
uses(DatabaseTransactions::class);

/** An Active parent plan with one expense group + one leaf ('A1' / 'A1.1', 100 EUR). */
function nhhpParentWithLeaf(): array
{
    $plan = BudgetPlan::factory()->create(['state' => Active::class]);
    $group = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Ausgaben', 'value' => Money::EUR(10000),
    ]);
    $leaf = $group->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 0, 'short_name' => 'A1.1', 'name' => 'Material', 'value' => Money::EUR(10000),
    ]);

    return [$plan, $group, $leaf];
}

function nhhpDraftAmendment(BudgetPlan $parent): BudgetPlan
{
    return BudgetPlan::create([
        'state' => Draft::class,
        'organization' => $parent->organization,
        'fiscal_year_id' => $parent->fiscal_year_id,
        'parent_plan_id' => $parent->id,
    ]);
}

function nhhpEditComponent(BudgetPlan $parent, BudgetPlan $amendment)
{
    return Livewire::test('pages::budget-plan.amendment-edit', ['plan_id' => $parent->id, 'amendment_id' => $amendment->id]);
}

/** Books against a leaf, wiring the (zahlung_id, zahlung_type) FK via a throwaway konto transaction. */
/**
 * Drive a subtree deletion in the amendment editor: the modal component owns the write and gets
 * the amendment id, which is what switches it from deleting to drafting `delete` change rows.
 */
function nhhpDeleteSubtree(BudgetPlan $parent, BudgetPlan $amendment, BudgetItem $item)
{
    return Livewire::test(DeleteSubtreeModal::class, [
        'planId' => $parent->id,
        'amendmentId' => $amendment->id,
    ])->call('confirmDelete', $item->id)->call('deleteItem');
}

function nhhpEditBookLeaf(BudgetItem $leaf): Booking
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

it('records a modify change row when editing a base item value, leaving the live row untouched', function (): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)
        ->set('items.'.$leaf->id.'.value', Money::EUR(15000))
        ->assertHasNoErrors();

    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();
    expect($change->action)->toBe(BudgetItemChangeAction::Modify)
        ->and((int) $change->diff['value']['from'])->toBe(10000)
        ->and((int) $change->diff['value']['to'])->toBe(15000);

    // the live parent-plan item is untouched
    expect((int) $leaf->fresh()->value->getAmount())->toBe(10000);
});

it('reflects an edited value back into the titles-table form and the group sum after a real browser round-trip', function (): void {
    // Reproduces the manual-test bug (B1): editing a value showed up correctly in the
    // reasons tab, but the titles-table input snapped back to the old value. That symptom
    // came from a naming collision — the JSON column used to be called `changes`, and
    // BudgetItemChange::fieldChange() read `$this->changes` from INSIDE the model, which
    // resolved to Eloquent's OWN internal dirty-tracking property of that exact name instead of
    // our column. Blade/AmendmentApplier accessed `$change->changes` from OUTSIDE the model, so
    // they went through the magic accessor and saw the correct value — only loadItems()'s
    // internal fieldChange() calls were broken. The column has since been renamed to `diff`
    // (see BudgetItemChange's class docblock), which removes the collision structurally; this
    // regression test is kept to guard the observable symptom either way.
    //
    // Passing a plain string mirrors what a real browser sends across the wire for the input: on
    // blur, `x-money-input` (a plain flux:input) posts back the literal (edited) text content of
    // the field — MoneySynth::hydrate() then converts it into a Money instance before this
    // component's updatedItems() ever sees it.
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    $lw = nhhpEditComponent($parent, $amendment)
        ->set('items.'.$leaf->id.'.value', '300')
        ->assertHasNoErrors();

    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();
    expect((int) $change->diff['value']['to'])->toBe(30000); // 300,00 € as cents, not 300 cents

    // the re-rendered titles-table input must show the NEW value, not fall back to the old one
    $lw->assertSet('items.'.$leaf->id.'.value', Money::EUR(30000));

    // the group sum (100 -> group had only this leaf) must reflect the edit too
    expect($lw->html())->toContain(Money::EUR(30000)->format());
});

it('converts every euro-decimal input format the browser could send into the correct integer cents', function (string $input, int $expectedCents): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)
        ->set('items.'.$leaf->id.'.value', $input)
        ->assertHasNoErrors();

    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();
    expect((int) $change->diff['value']['to'])->toBe($expectedCents);
})->with([
    'plain integer' => ['300', 30000],
    'decimal comma' => ['300,50', 30050],
    'thousands separator' => ['1.500,00', 150000],
    'formatted with euro sign' => ['152,05 €', 15205],
]);

it('updates "to" on a second edit of the same field while keeping the original "from"', function (): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    $lw->set('items.'.$leaf->id.'.value', Money::EUR(20000));

    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();
    expect((int) $change->diff['value']['from'])->toBe(10000)
        ->and((int) $change->diff['value']['to'])->toBe(20000);
});

it('drops the field (and the whole row once empty) when a value is reverted back to base', function (): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->exists())->toBeTrue();

    // revert back to the base (live) value of 100 EUR
    $lw->set('items.'.$leaf->id.'.value', Money::EUR(10000));

    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->exists())->toBeFalse();
});

it('accumulates multiple field edits on one item into a single change row', function (): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    $lw->set('items.'.$leaf->id.'.name', 'Neues Material');

    // the unique (budget_plan_id, budget_item_id) constraint means both edits share one row
    $rows = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->get();
    expect($rows)->toHaveCount(1);
    expect($rows->first()->diff)->toHaveKeys(['value', 'name']);
});

it('rings only the specific field that changed (F1), not the untouched sibling field', function (): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    // only `value` is touched — `name` must NOT get the amber ring
    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000))->assertHasNoErrors();

    $html = $lw->html();
    expect($html)->toContain('ring-amber-400')
        ->and($html)->toContain(__('budget-plan.amendment.field-was', ['value' => Money::EUR(10000)->format()]));

    // now also touch `name` — both fields ring, each showing its OWN old value
    $lw->set('items.'.$leaf->id.'.name', 'Neues Material')->assertHasNoErrors();
    $html = $lw->html();
    expect($html)->toContain(__('budget-plan.amendment.field-was', ['value' => 'Material']))
        ->and(substr_count((string) $html, 'ring-amber-400'))->toBe(2);
});

it('refuses to record a short_name change for a base item (F2), but still accepts it for the amendment\'s own additions', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    $lw->set('items.'.$leaf->id.'.short_name', 'A9.9')->assertHasNoErrors();

    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->exists())->toBeFalse()
        ->and($leaf->fresh()->short_name)->toBe('A1.1');

    // the base item's Titelnummer input is not wired for editing at all (no wire:model)
    expect($lw->html())->not->toContain('wire:model.live.blur="items.'.$leaf->id.'.short_name"');

    // an item the amendment itself added is a real row under the amendment plan — short_name stays editable
    $lw->call('addBudget', $group->id);
    $newItem = BudgetItem::where('budget_plan_id', $amendment->id)->where('parent_id', $group->id)->sole();

    $lw->set('items.'.$newItem->id.'.short_name', 'A1.9')->assertHasNoErrors();
    expect($newItem->fresh()->short_name)->toBe('A1.9');
});

it('creates a real budget_item under the amendment plus an add change row when a budget line is added', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)
        ->call('addBudget', $group->id)
        ->assertHasNoErrors();

    $newItem = BudgetItem::where('budget_plan_id', $amendment->id)->where('parent_id', $group->id)->sole();
    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $newItem->id)->sole();
    expect($change->action)->toBe(BudgetItemChangeAction::Add);
});

it('parks an unbooked base item for deletion without touching it, but refuses deletion for a booked item', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    nhhpDeleteSubtree($parent, $amendment, $leaf)->assertHasNoErrors();

    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();
    expect($change->action)->toBe(BudgetItemChangeAction::Delete);
    // the item itself is untouched — still live under the parent plan
    expect($leaf->fresh()->budget_plan_id)->toBe($parent->id);

    // undo puts it back into the normal (unmarked) state
    $lw->call('undoDelete', $leaf->id)->assertHasNoErrors();
    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->exists())->toBeFalse();

    // now book against the leaf and try again: deletion must be refused
    nhhpEditBookLeaf($leaf);
    nhhpDeleteSubtree($parent, $amendment, $leaf)->assertHasNoErrors();
    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->exists())->toBeFalse();
});

it('gives every rendered row a stable wire:key so morphdom can tell rows apart (B2)', function (): void {
    // Root cause of B2 (deleting an unbooked base item did nothing visible): the recursive
    // <x-budgetplan.item-group-amendment :wire:key="..."> call passed a key, but the component's
    // own root <div> never echoes $attributes, so Blade silently drops it — every row rendered
    // with NO wire:key at all. Livewire's morphdom then had no reliable per-row identity, so the
    // isDeleted-driven swap (dropdown-menu -> undo-button, a structurally different subtree)
    // could get morph-patched onto the wrong sibling instead of the row that was actually deleted.
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $sibling = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);

    $html = nhhpEditComponent($parent, $amendment)->html();

    expect($html)->toContain('wire:key="budget-item-'.$leaf->id.'"')
        ->and($html)->toContain('wire:key="budget-item-'.$sibling->id.'"')
        ->and($html)->toContain('wire:key="budget-item-'.$group->id.'"');
});

it('shows the delete badge/undo affordance on the deleted row, not a sibling row, after clicking delete', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $sibling = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    nhhpDeleteSubtree($parent, $amendment, $leaf)
        ->assertHasNoErrors()
        ->assertDispatched('budget-subtree-deleted');

    // the modal component owns the write, so the editor only learns about it through the event it
    // dispatches — in the browser Livewire routes that to the #[On] listener; here the two
    // components under test are separate instances, so the listener is called directly
    $lw->call('subtreeDeleted')->assertHasNoErrors();

    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();
    expect($change->action)->toBe(BudgetItemChangeAction::Delete);

    // the deleted row's own DOM node (identified by its now-stable wire:key) must carry the
    // undo affordance; the untouched sibling must not. Slice from each row's own wire:key up to
    // the next sibling's wire:key (or end of document) so the two rows can't bleed into each other.
    $html = $lw->html();
    $row = function (int $itemId) use ($html): string {
        $start = strpos((string) $html, 'wire:key="budget-item-'.$itemId.'"');
        $next = strpos((string) $html, 'wire:key="budget-item-', $start + 1);

        return substr((string) $html, $start, $next !== false ? $next - $start : null);
    };
    $leafRow = $row($leaf->id);
    $siblingRow = $row($sibling->id);

    expect($leafRow)->toContain('undoDelete('.$leaf->id.')')
        ->and($leafRow)->toContain(__('budget-plan.amendment.change.delete'))
        ->and($siblingRow)->not->toContain('undoDelete('.$leaf->id.')');
});

it('deletes an amendment-added item outright (item + change row), no delete-row parking', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    $lw->call('addBudget', $group->id);
    $newItem = BudgetItem::where('budget_plan_id', $amendment->id)->where('parent_id', $group->id)->sole();

    nhhpDeleteSubtree($parent, $amendment, $newItem)->assertHasNoErrors();

    expect(BudgetItem::find($newItem->id))->toBeNull()
        ->and(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $newItem->id)->exists())->toBeFalse();
});

it('leaves the base titles\' live positions alone when an own addition under them is deleted', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    // the plan editor numbers a new group's children from 1, so a base group often reads 1..n
    $leaf->update(['position' => 1]);
    $second = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 2, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    $third = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 3, 'short_name' => 'A1.3', 'name' => 'Reisen', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);
    nhhpEditComponent($parent, $amendment)->call('sort', $second->id, 0)->call('addBudget', $group->id);
    $typo = BudgetItem::where('budget_plan_id', $amendment->id)->sole();

    nhhpDeleteSubtree($parent, $amendment, $typo)->assertHasNoErrors();

    expect([$leaf->fresh()->position, $second->fresh()->position, $third->fresh()->position])->toBe([1, 2, 3]);

    // the drafted reorder still applies — its `from` values match the untouched live rows
    resolve(AmendmentApplier::class)->apply($amendment);

    expect($group->orderedChildren()->pluck('id')->all())->toBe([$second->id, $leaf->id, $third->id]);
});

it('leaves the base plan\'s live root positions alone when an own root addition is deleted', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group] = nhhpParentWithLeaf();
    $group->update(['position' => 1]);
    $secondRoot = $parent->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => 2,
        'short_name' => 'A2', 'name' => 'Verwaltung', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);
    nhhpEditComponent($parent, $amendment)->call('addGroup', BudgetType::EXPENSE);
    $ownRoot = BudgetItem::where('budget_plan_id', $amendment->id)->whereNull('parent_id')->sole();

    nhhpDeleteSubtree($parent, $amendment, $ownRoot)->assertHasNoErrors();

    expect([$group->fresh()->position, $secondRoot->fresh()->position])->toBe([1, 2]);
});

it('drafts a base branch deletion as one delete change row per item and drops own additions below it (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $sibling = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);
    nhhpEditComponent($parent, $amendment)->call('addBudget', $group->id);
    $ownItem = BudgetItem::where('budget_plan_id', $amendment->id)->where('parent_id', $group->id)->sole();

    nhhpDeleteSubtree($parent, $amendment, $group)
        ->assertHasNoErrors()
        ->assertDispatched('budget-subtree-deleted');

    // one row per base item, not a single collective change
    $changes = BudgetItemChange::where('budget_plan_id', $amendment->id)->get();
    expect($changes->pluck('budget_item_id')->sort()->values()->all())
        ->toBe(collect([$group->id, $leaf->id, $sibling->id])->sort()->values()->all())
        ->and($changes->every(fn (BudgetItemChange $change): bool => $change->action === BudgetItemChangeAction::Delete))->toBeTrue();

    // the base rows are untouched until the amendment is applied; the own addition never reached the plan
    expect($group->fresh())->not->toBeNull()
        ->and($leaf->fresh())->not->toBeNull()
        ->and($sibling->fresh())->not->toBeNull()
        ->and(BudgetItem::find($ownItem->id))->toBeNull();
});

it('refuses to draft the deletion of an item from a plan the amendment does not overlay (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    [, $foreignGroup] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpDeleteSubtree($parent, $amendment, $foreignGroup)->assertNotFound();

    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->exists())->toBeFalse();
});

it('refuses a base branch deletion when a leaf below the group is booked (OP#638)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    nhhpEditBookLeaf($leaf);

    nhhpDeleteSubtree($parent, $amendment, $group)
        ->assertSee('Material')
        ->assertNotDispatched('budget-subtree-deleted');

    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->exists())->toBeFalse();
});

it('records reordering of a base item as a position change without touching the live row', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $sibling = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)
        ->call('sort', $leaf->id, 1)
        ->assertHasNoErrors();

    $leafChange = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->first();
    $siblingChange = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $sibling->id)->first();

    expect($leafChange?->diff['position']['to'] ?? null)->toBe(1)
        ->and($siblingChange?->diff['position']['to'] ?? null)->toBe(0);

    // live rows never moved
    expect($leaf->fresh()->position)->toBe(0)
        ->and($sibling->fresh()->position)->toBe(1);
});

it('shows a drafted reorder in the editor and disables the moves at the list ends (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $sibling = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);

    // the order is read off the move handlers: each row offers "up" as its index - 1 and "down"
    // as its index + 1 (OP#586: the titles step no longer prints the names as plain text)
    nhhpEditComponent($parent, $amendment)
        ->assertSeeHtml("sort({$leaf->id}, 1)")
        ->assertDontSeeHtml("sort({$leaf->id}, -1)")
        ->call('sort', $leaf->id, 1)
        ->assertSeeHtml("sort({$sibling->id}, 1)")
        ->assertDontSeeHtml("sort({$leaf->id}, 2)")
        ->assertSeeHtml("sort({$leaf->id}, 0)");
});

it('refuses a sort target outside the sibling list without drafting a change (OP#644)', function (int $index): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)
        ->call('sort', $leaf->id, $index)
        ->assertHasNoErrors();

    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->exists())->toBeFalse();
})->with([-1, 1]);

it('sorts among its own siblings only, ignoring a parallel draft\'s additions to the same group (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $sibling = $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    // a parallel draft adds a title under the same base group first ...
    $parallel = nhhpDraftAmendment($parent);
    nhhpEditComponent($parent, $parallel)->call('addBudget', $group->id);
    $foreign = BudgetItem::where('budget_plan_id', $parallel->id)->sole();
    $foreign->update(['name' => 'Fremd']);
    // ... then this draft adds its own, so the group reads Material, Sonstiges, Neu here
    $amendment = nhhpDraftAmendment($parent);
    nhhpEditComponent($parent, $amendment)->call('addBudget', $group->id);
    $own = BudgetItem::where('budget_plan_id', $amendment->id)->sole();
    $own->update(['name' => 'Neu']);
    $foreignPosition = $foreign->position;

    nhhpEditComponent($parent, $amendment)
        ->assertSeeInOrder(['Material', 'Sonstiges', 'Neu'])
        ->assertDontSee('Fremd')
        ->assertSeeHtml("sort({$sibling->id}, 2)")
        ->call('sort', $sibling->id, 2)
        ->assertHasNoErrors()
        // now Material, Neu, Sonstiges: "Neu" can move up to 0, "Sonstiges" is last and can't move down
        ->assertSeeHtml("sort({$own->id}, 0)")
        ->assertDontSeeHtml("sort({$sibling->id}, 2)");

    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $foreign->id)->exists())->toBeFalse()
        ->and($foreign->fresh()->position)->toBe($foreignPosition);
});

it('drops the drafted reorder again when an item is moved back (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $group->children()->create([
        'budget_plan_id' => $parent->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 1, 'short_name' => 'A1.2', 'name' => 'Sonstiges', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);

    $component = nhhpEditComponent($parent, $amendment)->call('sort', $leaf->id, 1);
    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->count())->toBe(2);

    $component->call('sort', $leaf->id, 0);
    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->exists())->toBeFalse();
});

it('writes an own addition\'s position live and a base title\'s into the overlay when reordering (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    nhhpEditComponent($parent, $amendment)->call('addBudget', $group->id);
    $own = BudgetItem::where('budget_plan_id', $amendment->id)->sole();

    nhhpEditComponent($parent, $amendment)->call('sort', $own->id, 0);

    expect($own->fresh()->position)->toBe(0)
        ->and($leaf->fresh()->position)->toBe(0)
        ->and(BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole()->fieldChange('position'))
        ->toBe(['from' => 0, 'to' => 1]);
});

it('reorders root groups through the overlay (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group] = nhhpParentWithLeaf();
    $secondRoot = $parent->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => 1,
        'short_name' => 'A2', 'name' => 'Verwaltung', 'value' => Money::EUR(0),
    ]);
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)
        ->call('sort', $secondRoot->id, 0)
        ->assertSeeInOrder(['Verwaltung', 'Ausgaben']);

    expect([$group->fresh()->position, $secondRoot->fresh()->position])->toBe([0, 1])
        ->and(BudgetItemChange::where('budget_plan_id', $amendment->id)->pluck('budget_item_id')->sort()->values()->all())
        ->toBe(collect([$group->id, $secondRoot->id])->sort()->values()->all());
});

it('numbers a new title after its own plan\'s siblings, ignoring a parallel draft\'s additions (OP#644)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group] = nhhpParentWithLeaf();
    $parallel = nhhpDraftAmendment($parent);
    nhhpEditComponent($parent, $parallel)->call('addBudget', $group->id)->call('addBudget', $group->id);
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)->call('addBudget', $group->id);

    expect(BudgetItem::where('budget_plan_id', $amendment->id)->sole()->position)->toBe(1);
});

it('persists per-change reasons and the plan justification', function (): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();

    $lw->set('justification', '<p>Mehrbedarf wegen <strong>gestiegener</strong> Materialkosten</p>');
    $lw->set('reasonInputs.'.$change->id, '<p>Preissteigerung beim <em>Lieferanten</em></p>');

    expect($amendment->fresh()->justification)->toBe('<p>Mehrbedarf wegen <strong>gestiegener</strong> Materialkosten</p>')
        ->and($change->fresh()->reason)->toBe('<p>Preissteigerung beim <em>Lieferanten</em></p>');
});

it('cleans HTML the editor cannot produce out of the justification and the reasons (OP#668)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);
    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();

    $lw->set('justification', '<p onclick="alert(1)">ok</p><script>alert(1)</script>')
        ->assertHasNoErrors();
    $lw->set('reasonInputs.'.$change->id, '<p><a href="javascript:alert(1)">Lieferant</a></p>')
        ->assertHasNoErrors();

    expect($amendment->fresh()->justification)->toBe('<p>ok</p>')
        ->and($change->fresh()->reason)->toBe('<p><a>Lieferant</a></p>');
});

it('stores markup that only had forbidden content as an empty justification', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)->set('justification', '<img src=x onerror=alert(1)>');

    expect($amendment->fresh()->justification)->toBeNull();
});

it('stores a cleared editor as null instead of empty markup (OP#600)', function (string $emptyMarkup): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $amendment->update(['justification' => '<p>alt</p>']);
    $lw = nhhpEditComponent($parent, $amendment);
    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    $change = BudgetItemChange::where('budget_plan_id', $amendment->id)->where('budget_item_id', $leaf->id)->sole();
    $change->update(['reason' => '<p>alt</p>']);

    $lw->set('justification', $emptyMarkup);
    $lw->set('reasonInputs.'.$change->id, $emptyMarkup);

    expect($amendment->fresh()->justification)->toBeNull()
        ->and($change->fresh()->reason)->toBeNull();
})->with(['', '<p></p>']);

it('persists the amendment\'s optional name (F3) and shows it in the editor headline', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);

    $lw->set('name', 'Nachtrag Sommerfest')->assertHasNoErrors();

    expect($amendment->fresh()->name)->toBe('Nachtrag Sommerfest')
        ->and($lw->html())->toContain('Nachtrag Sommerfest');
});

it('is only reachable while the amendment is still Draft, redirecting elsewhere', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $amendment->state->transitionTo(Resolved::class);

    nhhpEditComponent($parent, $amendment)
        ->assertRedirect(route('budget-plan.view', $amendment->id));
});

it('404s the editor when the amendment does not belong to the given parent plan', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    [$otherParent] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($otherParent);

    nhhpEditComponent($parent, $amendment)->assertNotFound();
});

it('shows "Nachtrag erstellen" enabled on an Active plan and disabled otherwise, creating a Draft amendment on click', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf(); // Active

    $html = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $parent->id])
        ->assertSee(__('budget-plan.amendment.create'))
        ->call('createAmendment')
        ->assertHasNoErrors()
        ->html();

    // F7 (OP#581): "Nachtrag erstellen" lives in the actions dropdown as a real menu item now,
    // not a standalone header button — Flux renders every flux:menu.item with the
    // data-flux-menu-item marker, so its proximity to wire:click="createAmendment" pins the move
    // (a standalone flux:button never carries that marker).
    $pos = strpos((string) $html, 'wire:click="createAmendment"');
    expect($pos)->not->toBeFalse()
        ->and(substr((string) $html, max(0, $pos - 200), 200))->toContain('data-flux-menu-item');

    $amendment = BudgetPlan::query()->whereNotNull('parent_plan_id')->where('parent_plan_id', $parent->id)->sole();
    expect($amendment->state)->toBeInstanceOf(Draft::class)
        ->and($amendment->organization)->toBe($parent->organization)
        ->and($amendment->fiscal_year_id)->toBe($parent->fiscal_year_id);

    // a Draft (non-Active) plan must render the item disabled rather than hide it
    $draftPlan = BudgetPlan::create(['state' => Draft::class]);
    $html = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $draftPlan->id])->html();
    expect($html)->toContain(__('budget-plan.amendment.create'))
        ->and($html)->toContain('disabled');
});

it('refuses giving an addition a Titelnummer already used in the base plan or by another addition (OP#584)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $additions = collect(['A1.8', 'A1.9'])->map(fn (string $shortName, int $position) => BudgetItem::create([
        'budget_plan_id' => $amendment->id, 'parent_id' => $group->id, 'is_group' => false,
        'budget_type' => BudgetType::EXPENSE, 'position' => 8 + $position, 'short_name' => $shortName,
        'name' => 'Neu', 'value' => Money::EUR(0),
    ]));
    $addition = $additions->last();

    nhhpEditComponent($parent, $amendment)
        ->set("items.{$addition->id}.short_name", 'A1.1') // the base plan's leaf
        ->assertHasErrors("items.{$addition->id}.short_name")
        ->set("items.{$addition->id}.short_name", 'A1.8') // the amendment's other addition
        ->assertHasErrors("items.{$addition->id}.short_name")
        ->set("items.{$addition->id}.short_name", 'A1.2')
        ->assertHasNoErrors();

    expect($addition->fresh()->short_name)->toBe('A1.2');
});

it('shows Verschieben nach and the copy actions disabled in the amendment editor (OP#637)', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)
        ->assertSeeInOrder([
            __('budget-plan.edit.move-to'),
            __('budget-plan.edit.duplicate'),
            __('budget-plan.edit.copy-inverse'),
        ])
        ->assertDontSeeHtml("\$dispatch('move-item'")
        ->assertDontSeeHtml('copyItem(')
        ->assertDontSeeHtml('copyInverse(');
});

it('locks the plan and amendment ids against client-side tampering', function (string $property): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)->set($property, $parent->id);
})->with(['plan_id', 'amendment_id'])->throws(CannotUpdateLockedPropertyException::class);

it('refuses to draft a change against an item of an unrelated plan', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    [, , $foreignLeaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    expect(fn () => nhhpEditComponent($parent, $amendment)->set('items.'.$foreignLeaf->id.'.value', Money::EUR(99900)))
        ->toThrow(ModelNotFoundException::class);

    expect(BudgetItemChange::where('budget_item_id', $foreignLeaf->id)->exists())->toBeFalse();
});

it('refuses to add an item below a parent from an unrelated plan', function (): void {
    $this->actingAs(budgetManager());
    [$parent] = nhhpParentWithLeaf();
    [, $foreignGroup] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    expect(fn () => nhhpEditComponent($parent, $amendment)->call('addBudget', $foreignGroup->id))
        ->toThrow(ModelNotFoundException::class);

    expect($foreignGroup->children()->count())->toBe(1);
});

it('stops writing from an editor left open after the amendment left Draft', function (string $property): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $component = nhhpEditComponent($parent, $amendment);
    $amendment->state->transitionTo(Resolved::class);

    $property = str_replace('{leaf}', (string) $leaf->id, $property);
    $component->set($property, $property === 'justification' ? 'nachträglich' : Money::EUR(15000));

    expect(BudgetItemChange::where('budget_plan_id', $amendment->id)->exists())->toBeFalse()
        ->and($amendment->fresh()->justification)->toBeNull();
})->with(['items.{leaf}.value', 'justification']);

it('converts an added budget line into a group and back once it is empty (OP#596)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment)->call('addBudget', $group->id);
    $added = BudgetItem::where('budget_plan_id', $amendment->id)->sole();
    $added->update(['value' => Money::EUR(4200)]);

    $lw->call('convertToGroup', $added->id);

    // like ⚡plan-edit: the line's value moves onto an auto-added first child, drafted as an `add`
    $child = BudgetItem::where('parent_id', $added->id)->sole();
    expect($added->fresh()->is_group)->toBeTruthy()
        ->and((int) $child->value->getAmount())->toBe(4200)
        ->and($child->budget_plan_id)->toBe($amendment->id)
        ->and(BudgetItemChange::where('budget_item_id', $child->id)->sole()->action)->toBe(BudgetItemChangeAction::Add);

    $lw->call('convertToBudget', $added->id);
    expect($added->fresh()->is_group)->toBeTruthy(); // still has a child

    BudgetItemChange::where('budget_item_id', $child->id)->delete();
    $child->delete();
    $lw->call('convertToBudget', $added->id);
    expect($added->fresh()->is_group)->toBeFalsy();
});

it('refuses to change the kind of a base title (OP#596)', function (string $method): void {
    $this->actingAs(budgetManager());
    [$parent, , $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);

    nhhpEditComponent($parent, $amendment)->call($method, $leaf->id)->assertForbidden();

    expect($leaf->fresh()->is_group)->toBeFalsy();
})->with(['convertToGroup', 'convertToBudget']);

it('lists the changes on the reasons step and flags only the ones without a reason (OP#586)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);
    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    $lw->call('addBudget', $group->id);
    BudgetItemChange::where('budget_item_id', $leaf->id)->update(['reason' => '<p>Preise</p>']);

    $lw->call('goToStep', 5)->assertSet('step', 2);

    $html = $lw->html();
    expect(substr_count((string) $html, __('budget-plan.amendment.reason-missing')))->toBe(1)
        // the first change without a reason is preselected for editing
        ->and($lw->viewData('selected_change')->budget_item_id)->not->toBe($leaf->id);
});

it('jumps to the next change without a reason and wraps around (OP#586)', function (): void {
    $this->actingAs(budgetManager());
    [$parent, $group, $leaf] = nhhpParentWithLeaf();
    $amendment = nhhpDraftAmendment($parent);
    $lw = nhhpEditComponent($parent, $amendment);
    $lw->set('items.'.$leaf->id.'.value', Money::EUR(15000));
    $lw->call('addBudget', $group->id);
    $lw->call('addBudget', $group->id);
    [$first, $second, $third] = $lw->call('goToStep', 2)->viewData('ordered_changes')->all();
    $second->update(['reason' => '<p>schon begründet</p>']);

    $lw->call('selectChange', $first->id)->call('selectNextOpenChange')->assertSet('selectedChangeId', $third->id)
        ->call('selectNextOpenChange')->assertSet('selectedChangeId', $first->id);
});
