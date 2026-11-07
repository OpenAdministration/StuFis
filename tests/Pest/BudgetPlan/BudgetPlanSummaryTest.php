<?php

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\Models\Legacy\Booking;
use App\Models\Legacy\Project;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Draft;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

/**
 * OP#640: the summary cards above the plan tree — Plan / Gebucht / Beschlossen for income and
 * expense, and their Saldo — read the same BudgetPlanMeasures as the tree's columns.
 */
uses(DatabaseTransactions::class);

function summaryLeaf(BudgetPlan $plan, BudgetType $type, int $euros): BudgetItem
{
    return $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => $type, 'position' => 0,
        'short_name' => $type->numberPrefix().'1', 'name' => 'Titel', 'value' => Money::EUR($euros, true),
    ]);
}

/** Beschlossen: an approved project's post on the leaf's own side. */
function summaryCommit(BudgetItem $leaf, int $euros): void
{
    $isIncome = $leaf->budget_type === BudgetType::INCOME;

    Project::factory()->withState('ok-by-hv')->create()->posts()->create([
        'titel_id' => $leaf->id,
        'einnahmen' => $isIncome ? Money::EUR($euros, true) : Money::EUR(0),
        'ausgaben' => $isIncome ? Money::EUR(0) : Money::EUR($euros, true),
        'name' => 'Posten',
        'bemerkung' => '',
    ]);
}

/** Gebucht: a booking straight onto the leaf (the konto PK isn't auto-increment, see BudgetPlanUtilizationTest). */
function summaryBook(BudgetItem $leaf, string $euros, int $transactionId = 1): void
{
    $account = BankAccount::factory()->create();
    BankTransaction::factory()->create(['konto_id' => $account->id, 'id' => $transactionId]);

    Booking::create([
        'titel_id' => $leaf->id, 'user_id' => user()->id, 'kostenstelle' => 0,
        'zahlung_id' => $transactionId, 'zahlung_type' => $account->id, 'beleg_id' => 0, 'beleg_type' => '',
        'comment' => 'Buchung', 'value' => $euros, 'canceled' => 0,
    ]);
}

function summaryView(BudgetPlan $plan)
{
    return Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id]);
}

it('shows Plan, Gebucht and Beschlossen per side and their Saldo', function (): void {
    $this->actingAs(user());
    $plan = BudgetPlan::create(['state' => Draft::class]);
    summaryLeaf($plan, BudgetType::INCOME, 150);
    $expense = summaryLeaf($plan, BudgetType::EXPENSE, 100);
    summaryCommit($expense, 80);
    summaryBook($expense, '30.00');

    $view = summaryView($plan);
    $totals = $view->viewData('plan_totals');

    expect($totals['out']['planned'])->toEqual(Money::EUR(10000))
        ->and($totals['out']['committed'])->toEqual(Money::EUR(8000))
        ->and($totals['out']['booked'])->toEqual(Money::EUR(3000))
        ->and($totals['in']['planned'])->toEqual(Money::EUR(15000));

    $view->assertSeeInOrder([
        __('budget-plan.view.summary.income'), __('budget-plan.view.summary.income-open'), '150,00 €',
        __('budget-plan.view.summary.expense'), '80,00 €', __('budget-plan.item.meter.available'), '20,00 €', '100,00 €',
        __('budget-plan.view.summary.balance'),
    ])
        // Saldo: Gebucht 0 − 30, Beschlossen 0 − 80, Plan 150 − 100 — negatives with the real minus sign
        ->assertSee('−30,00 €')
        ->assertSee('−80,00 €')
        ->assertDontSee('-30,00 €')
        ->assertSee('+50,00 €')
        ->assertSee(__('budget-plan.view.summary.balance-hint'));
});

it('rolls a mounted plan up into all three measures of the summary', function (): void {
    $this->actingAs(user());
    $sub = BudgetPlan::create(['state' => Draft::class]);
    $subLeaf = summaryLeaf($sub, BudgetType::EXPENSE, 200);
    summaryCommit($subLeaf, 120);
    summaryBook($subLeaf, '45.00');

    $parent = BudgetPlan::create(['state' => Draft::class]);
    $parent->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'referenced_plan_id' => $sub->id,
    ]);

    expect(summaryView($parent)->viewData('plan_totals')['out'])->toEqual([
        'planned' => Money::EUR(20000),
        'booked' => Money::EUR(4500),
        'committed' => Money::EUR(12000),
    ]);
});

it('flags an overspent expense side and calls income past its plan Mehreinnahmen, unflagged', function (): void {
    $this->actingAs(user());
    $plan = BudgetPlan::create(['state' => Draft::class]);
    summaryCommit(summaryLeaf($plan, BudgetType::EXPENSE, 100), 160);
    summaryCommit(summaryLeaf($plan, BudgetType::INCOME, 100), 130);

    $html = summaryView($plan)
        ->assertSee(__('budget-plan.utilization.of-plan', ['percent' => 160]))
        ->assertSee(__('budget-plan.item.meter.overspent'))
        ->assertSee(__('budget-plan.view.summary.income-surplus'))
        ->html();

    // the tree rows below carry marks too, so look at the cards alone
    $incomeCard = Str::between($html, 'data-summary="in"', 'data-summary="out"');
    $expenseCard = Str::between($html, 'data-summary="out"', 'data-summary="balance"');

    expect($expenseCard)->toContain('data-utilization="critical"')
        // income is not graded by default: its 130 % carries no mark
        ->and($incomeCard)->not->toContain('data-utilization=');
});

it('leaves the summary to the delta box on an amendment', function (): void {
    $this->actingAs(user());
    $parent = BudgetPlan::factory()->create(['state' => Active::class]);
    $amendment = BudgetPlan::create([
        'state' => Draft::class, 'organization' => $parent->organization,
        'fiscal_year_id' => $parent->fiscal_year_id, 'parent_plan_id' => $parent->id,
    ]);

    summaryView($amendment)
        ->assertViewHas('plan_totals', null)
        ->assertDontSeeHtml('data-summary="balance"');
});
