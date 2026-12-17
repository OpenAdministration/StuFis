<?php

use App\Livewire\BudgetPlan\ChangeStateModal;
use App\Models\BudgetItem;
use App\Models\BudgetItemChange;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemChangeAction;
use App\Models\Enums\BudgetType;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\Models\Legacy\Booking;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Completed;
use App\States\BudgetPlan\Draft;
use App\States\BudgetPlan\Resolved;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

/**
 * OP#589 F6: the state dialog warns before a step that ends the plan's editable/deletable range.
 * OP#589 F2: once something has been booked on a plan, it may no longer fall back out of the
 * live (Active or later) range; reactivating a Completed plan stays possible.
 */
uses(DatabaseTransactions::class);

/**
 * @return array<int, mixed>
 */
function lockPlanWithLeaf(string $state): array
{
    $plan = BudgetPlan::factory()->create(['state' => $state]);
    $leaf = $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Material', 'value' => Money::EUR(10000),
    ]);

    return [$plan, $leaf];
}

function lockBook(BudgetItem $leaf): Booking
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

it('warns when the picked state ends the editable range', function (string $from, string $to): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => $from]);

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', $to)
        ->assertSee(__('budget-plan.view.state-modal.lock-warning-heading'));
})->with([
    'resolved -> approved' => [Resolved::class, 'approved'],
    'draft -> declined' => [Draft::class, 'declined'],
]);

it('tells that rolling back stays possible until something is booked', function (): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => Resolved::class]);

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', 'approved')
        ->assertSee(__('budget-plan.view.state-modal.lock-warning-rollback'));
});

it('does not promise a rollback out of the terminal Declined state', function (): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => Draft::class]);

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', 'declined')
        ->assertSee(__('budget-plan.view.state-modal.lock-warning-heading'))
        ->assertDontSee(__('budget-plan.view.state-modal.lock-warning-rollback'));
});

it('does not warn while the plan stays editable or already is locked', function (string $from, string $to): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => $from]);

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', $to)
        ->assertDontSee(__('budget-plan.view.state-modal.lock-warning-heading'));
})->with([
    'draft -> resolved' => [Draft::class, 'resolved'],
    'approved -> resolved' => [Approved::class, 'resolved'],
    'approved -> active' => [Approved::class, 'active'],
]);

it('lets an active plan without bookings step back to Approved', function (): void {
    $this->actingAs($budgetManager = budgetManager());
    [$plan] = lockPlanWithLeaf(Active::class);

    expect($budgetManager->can('transition-to', [$plan, new Approved($plan)]))->toBeTrue();
});

it('refuses Active -> Approved once something has been booked on the plan', function (): void {
    $this->actingAs($budgetManager = budgetManager());
    [$plan, $leaf] = lockPlanWithLeaf(Active::class);
    lockBook($leaf);

    expect($budgetManager->can('transition-to', [$plan, new Approved($plan)]))->toBeFalse();

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->assertSee(__('budget-plan.view.state-modal.locked-by-bookings'))
        ->set('newState', 'approved')
        ->call('changeState')
        ->assertForbidden();

    expect($plan->fresh()->state)->toBeInstanceOf(Active::class);
});

it('still lets a booked Completed plan be reactivated', function (): void {
    $this->actingAs($budgetManager = budgetManager());
    [$plan, $leaf] = lockPlanWithLeaf(Completed::class);
    lockBook($leaf);

    expect($budgetManager->can('transition-to', [$plan, new Active($plan)]))->toBeTrue();
});

it('refuses reverting an amendment whose added title has been booked', function (): void {
    $this->actingAs($budgetManager = budgetManager());
    [$parent] = lockPlanWithLeaf(Active::class);
    $amendment = BudgetPlan::create([
        'state' => Active::class,
        'fiscal_year_id' => $parent->fiscal_year_id,
        'parent_plan_id' => $parent->id,
    ]);
    // an applied addition lives under the parent plan, recorded by the amendment's change row
    $added = $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 1,
        'short_name' => 'A2', 'name' => 'Neu', 'value' => Money::EUR(2000),
    ]);
    BudgetItemChange::create([
        'budget_plan_id' => $amendment->id, 'budget_item_id' => $added->id,
        'action' => BudgetItemChangeAction::Add,
    ]);

    expect($budgetManager->can('transition-to', [$amendment, new Approved($amendment)]))->toBeTrue();

    lockBook($added);

    expect($budgetManager->can('transition-to', [$amendment, new Approved($amendment)]))->toBeFalse();
});

it('does not lock an amendment revert over bookings on base titles it merely modified', function (): void {
    $this->actingAs($budgetManager = budgetManager());
    [$parent, $leaf] = lockPlanWithLeaf(Active::class);
    lockBook($leaf);
    $amendment = BudgetPlan::create([
        'state' => Active::class,
        'fiscal_year_id' => $parent->fiscal_year_id,
        'parent_plan_id' => $parent->id,
    ]);
    BudgetItemChange::create([
        'budget_plan_id' => $amendment->id, 'budget_item_id' => $leaf->id,
        'action' => BudgetItemChangeAction::Modify,
        'diff' => ['value' => ['from' => 10000, 'to' => 20000]],
    ]);

    expect($budgetManager->can('transition-to', [$amendment, new Approved($amendment)]))->toBeTrue();
});
