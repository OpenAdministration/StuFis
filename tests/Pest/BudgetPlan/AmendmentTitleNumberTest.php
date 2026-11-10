<?php

use App\Livewire\BudgetPlan\ChangeStateModal;
use App\Models\BudgetItem;
use App\Models\BudgetItemChange;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemChangeAction;
use App\Models\Enums\BudgetType;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Draft;
use App\States\BudgetPlan\Resolved;
use App\Support\Budget\AmendmentConflictException;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

/**
 * OP#584: Titelnummer (short_name) uniqueness across amendments.
 *
 *  - parallel amendments may draft the same new Titelnummer, but only the first one applied wins
 *  - amendments stack: once one is Active, the next is drafted against the plan it produced
 *  - an amendment drafted after another was applied can never re-add that one's Titelnummer
 *
 * Checked on both activation paths: the ⚡plan-view state gate and the AmendmentApplier itself
 * (which stufis:apply-due-amendments reaches without going through the gate).
 */
uses(DatabaseTransactions::class);

/** An Active plan with one expense group A1 holding a single leaf A1.1 (100€).
 * @return array<int, mixed> */
function titleNumberBasePlan(): array
{
    $plan = BudgetPlan::factory()->create(['state' => Active::class]);
    $group = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Ausgaben', 'value' => Money::EUR(10000),
    ]);
    $group->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 0, 'short_name' => 'A1.1', 'name' => 'Material', 'value' => Money::EUR(10000),
    ]);

    return [$plan, $group];
}

function titleNumberDraftAmendment(BudgetPlan $parent): BudgetPlan
{
    return BudgetPlan::create([
        'state' => Draft::class,
        'organization' => $parent->organization,
        'fiscal_year_id' => $parent->fiscal_year_id,
        'parent_plan_id' => $parent->id,
    ]);
}

/** Draft an addition of $shortName under $group, owned by $amendment until it is applied. */
function titleNumberAdd(BudgetPlan $amendment, BudgetItem $group, string $shortName): BudgetItem
{
    $item = BudgetItem::create([
        'budget_plan_id' => $amendment->id, 'parent_id' => $group->id, 'is_group' => false,
        'budget_type' => BudgetType::EXPENSE, 'position' => 9, 'short_name' => $shortName,
        'name' => 'Neu', 'value' => Money::EUR(2000),
    ]);
    BudgetItemChange::create([
        'budget_plan_id' => $amendment->id, 'budget_item_id' => $item->id,
        'action' => BudgetItemChangeAction::Add,
    ]);

    return $item;
}

function titleNumberModify(BudgetPlan $amendment, BudgetItem $item, int $toCents): void
{
    BudgetItemChange::create([
        'budget_plan_id' => $amendment->id, 'budget_item_id' => $item->id,
        'action' => BudgetItemChangeAction::Modify,
        'diff' => ['value' => ['from' => (int) $item->fresh()->value->getAmount(), 'to' => $toCents]],
    ]);
}

/** Drive $plan through the ⚡plan-view state gate, one forward step per entry of $states. */
function titleNumberAdvance(BudgetPlan $plan, string ...$states): void
{
    foreach ($states as $state) {
        Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
            ->set('newState', $state)
            ->call('changeState')
            ->assertHasNoErrors();
    }
}

it('lets parallel amendments draft the same new Titelnummer, applies the first and rejects the second', function (): void {
    $this->actingAs(budgetManager());
    [$base, $group] = titleNumberBasePlan();
    $first = titleNumberDraftAmendment($base);
    $second = titleNumberDraftAmendment($base);
    titleNumberAdd($first, $group, 'A1.2');
    $secondItem = titleNumberAdd($second, $group, 'A1.2');

    // neither is applied yet, so both may move up to Approved in parallel
    titleNumberAdvance($first, 'resolved', 'approved');
    titleNumberAdvance($second, 'resolved', 'approved');

    titleNumberAdvance($first, 'active');

    Livewire::test(ChangeStateModal::class, ['planId' => $second->id])
        ->set('newState', 'active')
        ->call('changeState')
        ->assertHasErrors('newState');

    expect($second->fresh()->state)->toBeInstanceOf(Approved::class)
        ->and($secondItem->fresh()->budget_plan_id)->toBe($second->id)
        ->and($base->budgetItems()->where('short_name', 'A1.2')->count())->toBe(1);
});

it('rejects the second of two parallel amendments adding the same Titelnummer when activated outside the state gate', function (): void {
    [$base, $group] = titleNumberBasePlan();
    $first = titleNumberDraftAmendment($base);
    $second = titleNumberDraftAmendment($base);
    titleNumberAdd($first, $group, 'A1.2');
    titleNumberAdd($second, $group, 'A1.2');
    foreach ([$first, $second] as $amendment) {
        $amendment->state->transitionTo(Resolved::class);
        $amendment->state->transitionTo(Approved::class);
    }

    // the path stufis:apply-due-amendments takes: transitionTo() straight on the model
    $first->fresh()->state->transitionTo(Active::class);

    expect(fn () => $second->fresh()->state->transitionTo(Active::class))
        ->toThrow(AmendmentConflictException::class);
    expect($second->fresh()->state)->toBeInstanceOf(Approved::class)
        ->and($base->budgetItems()->where('short_name', 'A1.2')->count())->toBe(1);
});

it('stacks amendments: each one builds on the plan the previously applied ones produced', function (): void {
    $this->actingAs(budgetManager());
    [$base, $group] = titleNumberBasePlan();

    $first = titleNumberDraftAmendment($base);
    $added = titleNumberAdd($first, $group, 'A1.2');
    titleNumberAdvance($first, 'resolved', 'approved', 'active');

    // drafted on top of the first: changes the title the first one added and adds another
    $second = titleNumberDraftAmendment($base);
    titleNumberModify($second, $added, 3000);
    titleNumberAdd($second, $group, 'A1.3');
    titleNumberAdvance($second, 'resolved', 'approved', 'active');

    // and on top of both
    $third = titleNumberDraftAmendment($base);
    titleNumberModify($third, $added, 4000);
    titleNumberAdvance($third, 'resolved', 'approved', 'active');

    expect($first->fresh()->state)->toBeInstanceOf(Active::class)
        ->and($second->fresh()->state)->toBeInstanceOf(Active::class)
        ->and($third->fresh()->state)->toBeInstanceOf(Active::class)
        ->and($base->budgetItems()->orderBy('short_name')->pluck('short_name')->all())
        ->toBe(['A1', 'A1.1', 'A1.2', 'A1.3'])
        ->and((int) $added->fresh()->value->getAmount())->toBe(4000);
});

it('keeps an amendment drafted after another was applied from re-adding that one\'s Titelnummer', function (): void {
    $this->actingAs(budgetManager());
    [$base, $group] = titleNumberBasePlan();

    $first = titleNumberDraftAmendment($base);
    titleNumberAdd($first, $group, 'A1.2');
    titleNumberAdvance($first, 'resolved', 'approved', 'active');

    $second = titleNumberDraftAmendment($base);
    titleNumberAdd($second, $group, 'A1.2');

    // blocked at the very first forward step already
    Livewire::test(ChangeStateModal::class, ['planId' => $second->id])
        ->set('newState', 'resolved')
        ->call('changeState')
        ->assertHasErrors('newState');
    expect($second->fresh()->state)->toBeInstanceOf(Draft::class);

    // and the applier refuses it even when the gate is bypassed
    $second->state->transitionTo(Resolved::class);
    $second->state->transitionTo(Approved::class);
    expect(fn () => $second->fresh()->state->transitionTo(Active::class))
        ->toThrow(AmendmentConflictException::class);
    expect($base->budgetItems()->where('short_name', 'A1.2')->count())->toBe(1);
});
