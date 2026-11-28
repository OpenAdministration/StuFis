<?php

use App\Livewire\BudgetPlan\ChangeStateModal;
use App\Models\BudgetPlan;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Completed;
use App\States\BudgetPlan\Declined;
use App\States\BudgetPlan\Draft;
use App\States\BudgetPlan\Resolved;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

/**
 * OP#589 F7: Declined is a one-way archive exit for a plan the committee did not adopt —
 * reachable only from Draft, with no outgoing arc, and neither editable nor deletable.
 */
uses(DatabaseTransactions::class);

it('lets a draft plan be declined through the state dialog', function (): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::create(['state' => Draft::class]);

    Livewire::test(ChangeStateModal::class, ['planId' => $plan->id])
        ->set('newState', 'declined')
        ->call('changeState')
        ->assertHasNoErrors();

    expect($plan->fresh()->state)->toBeInstanceOf(Declined::class);
});

it('only offers Declined from Draft', function (string $state): void {
    $plan = BudgetPlan::create(['state' => $state]);

    expect($plan->state->canTransitionTo(Declined::class))->toBeFalse();
})->with([
    'resolved' => [Resolved::class],
    'approved' => [Approved::class],
    'active' => [Active::class],
    'completed' => [Completed::class],
]);

it('has no way out of Declined', function (): void {
    $plan = BudgetPlan::create(['state' => Declined::class]);

    expect($plan->state->transitionableStates())->toBe([]);
});

it('keeps a declined plan frozen and undeletable', function (): void {
    $this->actingAs($budgetManager = budgetManager());
    $plan = BudgetPlan::create(['state' => Declined::class]);

    expect($plan->isEditable())->toBeFalse()
        ->and($budgetManager->can('delete', $plan))->toBeFalse();
});

it('does not list a declined amendment as open on its parent plan', function (): void {
    $this->actingAs(budgetManager());
    $parent = BudgetPlan::factory()->create(['state' => Active::class]);
    $declined = BudgetPlan::create([
        'state' => Declined::class,
        'name' => 'Abgelehnter Nachtrag',
        'fiscal_year_id' => $parent->fiscal_year_id,
        'parent_plan_id' => $parent->id,
    ]);
    $open = BudgetPlan::create([
        'state' => Draft::class,
        'name' => 'Offener Nachtrag',
        'fiscal_year_id' => $parent->fiscal_year_id,
        'parent_plan_id' => $parent->id,
    ]);

    Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $parent->id])
        ->assertViewHas('open_amendments', fn ($amendments): bool => $amendments->pluck('id')->all() === [$open->id]);
});
