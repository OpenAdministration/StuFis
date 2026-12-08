<?php

use App\Models\BudgetPlan;
use App\States\BudgetPlan\Draft;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

/**
 * Plan preselection on the DATEV export page (OP#673): the plan view and the booking history
 * deep-link with ?planId=…, which must win over the newest-plan default.
 */
uses(DatabaseTransactions::class);

function datevPagePlan(): BudgetPlan
{
    return BudgetPlan::create(['state' => Draft::class, 'organization' => 'DATEV page test']);
}

it('preselects the plan from the planId deep link', function (): void {
    $linked = datevPagePlan();
    datevPagePlan();

    Livewire::withQueryParams(['planId' => $linked->id])
        ->actingAs(budgetManager())
        ->test('pages::datev-export')
        ->assertSet('planId', $linked->id);
});

it('preselects the newest plan without a deep link', function (): void {
    datevPagePlan();

    Livewire::actingAs(budgetManager())
        ->test('pages::datev-export')
        ->assertSet('planId', BudgetPlan::newest()->id);
});

it('denies the page to users without the finance role', function (): void {
    Livewire::actingAs(user())
        ->test('pages::datev-export')
        ->assertForbidden();
});
