<?php

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\Enums\UtilizationLevel;
use App\Models\Legacy\Project;
use App\Models\Setting;
use App\States\BudgetPlan\Draft;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/** A plan with one bookable leaf of 100 € on the given side; returns [plan, leaf]. */
function utilizationLeaf(BudgetType $type = BudgetType::EXPENSE): array
{
    $plan = BudgetPlan::create(['state' => Draft::class]);
    $leaf = $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => $type, 'position' => 0,
        'short_name' => $type->numberPrefix().'1', 'name' => 'Material', 'value' => Money::EUR(100, true),
    ]);

    return [$plan, $leaf];
}

/**
 * Commit $euros against the leaf through an approved project's post (counts as Beschlossen). The
 * amount goes on the leaf's own side — on an income titel, ausgaben would count negative.
 */
function commitToLeaf(BudgetItem $leaf, int $euros): void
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
it('grades an expense figure against the default 100 % / 150 % thresholds', function (int $euros, UtilizationLevel $expected): void {
    expect(UtilizationLevel::of(Money::EUR($euros, true), Money::EUR(100, true)))->toBe($expected);
})->with([
    'under plan' => [80, UtilizationLevel::Normal],
    'exactly at plan' => [100, UtilizationLevel::Normal],
    'just over plan' => [101, UtilizationLevel::Warning],
    'exactly at critical' => [150, UtilizationLevel::Warning],
    'past critical' => [151, UtilizationLevel::Critical],
]);

it('rounds the shown percentage up so it never contradicts the level', function (string $euros, int $expected): void {
    expect(UtilizationLevel::percent(Money::EUR($euros, true), Money::EUR(1000, true)))->toBe($expected);
})->with([
    'just over plan reads above 100' => ['1004', 101],   // flagged as a warning, so must not read 100 %
    'exact figure is not bumped' => ['1100', 110],       // a float ratio would ceil 110.000…01 to 111
    'just under critical stays at it' => ['1496', 150],  // still a warning: 150 is not above 150
    'under plan' => ['992', 100],                         // not flagged: 100 is not above 100
    'negative (refunds)' => ['-91', -9],
]);

it('flags any amount on an unbudgeted expense title as critical', function (): void {
    expect(UtilizationLevel::of(Money::EUR(1, true), Money::EUR(0)))->toBe(UtilizationLevel::Critical)
        ->and(UtilizationLevel::of(Money::EUR(0), Money::EUR(0)))->toBe(UtilizationLevel::Normal)
        ->and(UtilizationLevel::percent(Money::EUR(1, true), Money::EUR(0)))->toBeNull();
});

it('does not flag the income side by default', function (): void {
    expect(UtilizationLevel::of(Money::EUR(500, true), Money::EUR(100, true), BudgetType::INCOME))
        ->toBe(UtilizationLevel::Normal);
});

it('grades each budget side only while its setting is on', function (): void {
    Setting::set('budget.utilization.expense', false);
    Setting::set('budget.utilization.income', true);

    expect(UtilizationLevel::of(Money::EUR(500, true), Money::EUR(100, true), BudgetType::EXPENSE))->toBe(UtilizationLevel::Normal)
        ->and(UtilizationLevel::of(Money::EUR(500, true), Money::EUR(100, true), BudgetType::INCOME))->toBe(UtilizationLevel::Critical);
});

it('reads the thresholds from the instance settings', function (): void {
    Setting::set('budget.utilization.warning_percent', 110);
    Setting::set('budget.utilization.critical_percent', 130);

    expect(UtilizationLevel::of(Money::EUR(105, true), Money::EUR(100, true)))->toBe(UtilizationLevel::Normal)
        ->and(UtilizationLevel::of(Money::EUR(120, true), Money::EUR(100, true)))->toBe(UtilizationLevel::Warning)
        ->and(UtilizationLevel::of(Money::EUR(140, true), Money::EUR(100, true)))->toBe(UtilizationLevel::Critical);
});

it('marks an overspent committed figure in the plan tree with icon and screen-reader text', function (): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf();
    commitToLeaf($leaf, 160);

    $this->get(route('budget-plan.view', $plan->id))
        ->assertOk()
        ->assertSee('data-utilization="critical"', false)
        ->assertDontSee('data-utilization="warning"', false) // Gebucht (0 €) is graded separately
        ->assertSee(__('budget-plan.utilization.critical'))
        ->assertSee(__('budget-plan.utilization.of-plan', ['percent' => 160]));
});

it('leaves titles within plan unmarked in the plan tree', function (): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf();
    commitToLeaf($leaf, 100);

    $this->get(route('budget-plan.view', $plan->id))
        ->assertOk()
        ->assertDontSee('data-utilization=', false);
});

it('marks an income title in the plan tree once income grading is switched on', function (): void {
    $this->actingAs(user());
    Setting::set('budget.utilization.income', true);
    [$plan, $leaf] = utilizationLeaf(BudgetType::INCOME);
    commitToLeaf($leaf, 160);

    $this->get(route('budget-plan.view', $plan->id))
        ->assertOk()
        ->assertSee('data-utilization="critical"', false);
});

it('does not mark an income title that exceeds its plan', function (): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf(BudgetType::INCOME);
    commitToLeaf($leaf, 160);

    $this->get(route('budget-plan.view', $plan->id))
        ->assertOk()
        ->assertDontSee('data-utilization=', false);
});
