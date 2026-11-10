<?php

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\Enums\UtilizationLevel;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\Models\Legacy\Booking;
use App\Models\Legacy\Project;
use App\Models\Setting;
use App\States\BudgetPlan\Draft;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

/** A plan with one bookable leaf of 100 € on the given side; returns [plan, leaf].
 * @return array<int, mixed> */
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

/** Book $euros straight onto the leaf, with no project behind it (counts as Gebucht only). */
function bookOntoLeaf(BudgetItem $leaf, string $euros): void
{
    // the konto PK isn't auto-increment, so the id is set explicitly (see BudgetPlanItemViewTest)
    $account = BankAccount::factory()->create();
    BankTransaction::factory()->create(['konto_id' => $account->id, 'id' => 1]);

    Booking::create([
        'titel_id' => $leaf->id, 'user_id' => user()->id, 'kostenstelle' => 0,
        'zahlung_id' => 1, 'zahlung_type' => $account->id, 'beleg_id' => 0, 'beleg_type' => '',
        'comment' => 'Buchung', 'value' => $euros, 'canceled' => 0,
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

it('grades a group by its summed figures against its summed plan', function (int $overEuros, int $expectedMarks): void {
    $this->actingAs(user());
    $plan = BudgetPlan::create(['state' => Draft::class]);
    $group = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Gruppe', 'value' => Money::EUR(200, true),
    ]);
    [$over, $under] = collect(['A1.1', 'A1.2'])->map(fn (string $number, int $i) => $group->children()->create([
        'budget_plan_id' => $plan->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => $i, 'short_name' => $number, 'name' => 'Titel', 'value' => Money::EUR(100, true),
    ]))->all();
    commitToLeaf($over, $overEuros);
    commitToLeaf($under, 20);

    $html = $this->get(route('budget-plan.view', $plan->id))->assertOk()->content();

    // the overspent titel is always marked; the group only once its own sum passes its plan —
    // and with it the expense card of the plan summary, whose total is that same group (OP#640)
    expect(substr_count((string) $html, 'data-utilization='))->toBe($expectedMarks);
})->with([
    'group within plan despite an overspent titel' => [160, 1], // 180 of 200 €
    'group over plan itself' => [220, 3],                        // 240 of 200 €: titel, group, summary
]);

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

it('grades the item-view meter with the configured thresholds instead of a hard 100 %', function (): void {
    $this->actingAs(user());
    Setting::set('budget.utilization.warning_percent', 120);
    [$plan, $leaf] = utilizationLeaf();
    commitToLeaf($leaf, 110); // over plan, but below the raised warning threshold

    $this->get(route('budget-plan.item.view', [$plan->id, $leaf->id]))
        ->assertOk()
        ->assertSee('110 %')
        ->assertSee(__('budget-plan.item.meter.overspent')) // the factual overrun figure still shows
        ->assertDontSee('data-utilization=', false);
});

it('marks the item-view meter once the warning threshold is passed', function (): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf();
    commitToLeaf($leaf, 120);

    $this->get(route('budget-plan.item.view', [$plan->id, $leaf->id]))
        ->assertOk()
        ->assertSee('data-utilization="warning"', false)
        ->assertSee(__('budget-plan.utilization.warning'));
});

it('measures the meter against Gebucht when it exceeds Beschlossen', function (): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf();
    bookOntoLeaf($leaf, '120'); // booked without a project: Beschlossen stays 0 €

    $this->get(route('budget-plan.item.view', [$plan->id, $leaf->id]))
        ->assertOk()
        ->assertSee('120 % '.__('budget-plan.item.meter.of-soll'))
        ->assertSee(__('budget-plan.item.meter.overspent'))
        ->assertDontSee(__('budget-plan.item.meter.available'));
});

it('draws the critical-threshold marker only once the meter runs past it', function (int $euros, bool $expectMarker): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf();
    commitToLeaf($leaf, $euros);

    $response = $this->get(route('budget-plan.item.view', [$plan->id, $leaf->id]))->assertOk();

    $expectMarker
        ? $response->assertSee('data-marker="critical"', false)->assertSee(__('budget-plan.item.meter.critical', ['percent' => 150]))
        : $response->assertDontSee('data-marker="critical"', false);
})->with([
    'over plan, below critical' => [140, false],
    'past critical' => [160, true],
]);

it('refuses to render the meter for a titel that was not run through BudgetPlanMeasures', function (): void {
    [, $leaf] = utilizationLeaf();

    expect(fn () => $this->blade('<x-budgetplan.consumption-meter :item="$item"/>', ['item' => $leaf]))
        ->toThrow(Exception::class, 'without its figures');
});

it('extends the meter left of a 0 marker when refunds make Gebucht negative', function (): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf();
    commitToLeaf($leaf, 50);
    bookOntoLeaf($leaf, '-25'); // refunds outweigh the bookings

    $html = $this->get(route('budget-plan.item.view', [$plan->id, $leaf->id]))
        ->assertOk()
        ->assertSee('data-marker="zero"', false)
        ->content();

    // track −25 € … 100 €: the refund covers 20 %, the committed 50 € the next 40 %, and the
    // 0 line sits at 20 % — nothing overflows the bar
    expect($html)->toContain('width: 20%')
        ->toContain('width: 40%')
        ->toContain('left: 20%');
});

it('draws no 0 marker while Gebucht is not negative', function (): void {
    $this->actingAs(user());
    [$plan, $leaf] = utilizationLeaf();
    commitToLeaf($leaf, 50);

    $this->get(route('budget-plan.item.view', [$plan->id, $leaf->id]))
        ->assertOk()
        ->assertDontSee('data-marker="zero"', false);
});
