<?php

use App\Models\BudgetPlan;
use App\Models\FiscalYear;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Completed;
use App\States\BudgetPlan\Draft;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

function currentIndexYear(): FiscalYear
{
    return FiscalYear::factory()->create(['start_date' => today()->subMonths(3), 'end_date' => today()->addMonths(9)]);
}

function pastIndexYear(): FiscalYear
{
    return FiscalYear::factory()->create(['start_date' => today()->subYears(2), 'end_date' => today()->subYear()]);
}

it('renders the index with plan labels and state, without debug strings or raw keys', function (): void {
    $this->actingAs(user());

    $year = currentIndexYear();
    $assigned = BudgetPlan::create([
        'state' => Draft::class, 'fiscal_year_id' => $year->id, 'organization' => 'AStA',
    ]);
    BudgetPlan::create([
        'state' => Draft::class, 'organization' => 'Waisenplan',
    ]);

    $response = $this->get(route('budget-plan.index'));

    $response->assertOk()
        ->assertSee('AStA')
        ->assertSee('Waisenplan')
        ->assertSee(__('budget-plan.index.orphaned-plans'))
        ->assertSee($assigned->state->label())
        // the old debug placeholders are gone
        ->assertDontSee('ohhneee')
        ->assertDontSee('budget-plan.plan?');
});

it('lists open fiscal years without plans with a placeholder', function (): void {
    $this->actingAs(user());

    $empty = FiscalYear::factory()->create(['start_date' => today()->addYear(), 'end_date' => today()->addYears(2)]);

    $this->get(route('budget-plan.index'))
        ->assertOk()
        ->assertSee($empty->label())
        ->assertSee(__('budget-plan.index.no-plans'));
});

it('lists an amendment under its plan by its own label, without a second type marker', function (): void {
    $this->actingAs(user());

    $year = currentIndexYear();
    $parent = BudgetPlan::create([
        'state' => Draft::class, 'fiscal_year_id' => $year->id, 'organization' => 'AStA',
    ]);
    $unnamed = BudgetPlan::create([
        'state' => Draft::class, 'fiscal_year_id' => $year->id, 'parent_plan_id' => $parent->id,
    ]);
    $named = BudgetPlan::create([
        'state' => Draft::class, 'fiscal_year_id' => $year->id, 'parent_plan_id' => $parent->id,
        'name' => 'Nachtrag Sommerfest',
    ]);

    $response = $this->get(route('budget-plan.index'));

    $response->assertOk()
        ->assertSee(route('budget-plan.view', $unnamed->id), false)
        // an unnamed amendment says what it is through its label alone — no badge repeating it
        ->assertSee($unnamed->label())
        ->assertSee($named->label())
        ->assertSeeInOrder(['AStA', $unnamed->label()]);
});

it('opens current and future years and past years with an Active plan, collapses the rest', function (): void {
    $this->actingAs(user());

    $future = FiscalYear::factory()->create(['start_date' => today()->addYear(), 'end_date' => today()->addYears(2)]);
    $current = currentIndexYear();
    BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => $current->id, 'organization' => 'Laufender Entwurf']);
    $pastActive = pastIndexYear();
    BudgetPlan::create(['state' => Active::class, 'fiscal_year_id' => $pastActive->id, 'organization' => 'Noch aktiv']);
    $pastDone = FiscalYear::factory()->create(['start_date' => today()->subYears(3), 'end_date' => today()->subYears(2)]);
    BudgetPlan::create(['state' => Completed::class, 'fiscal_year_id' => $pastDone->id, 'organization' => 'Längst abgeschlossen']);

    // every section is rendered; Alpine opens/closes it from the default passed to planListSection
    $this->get(route('budget-plan.index'))
        ->assertOk()
        ->assertSee("planListSection('year-{$future->id}', true)", false)
        ->assertSee("planListSection('year-{$current->id}', true)", false)
        ->assertSee("planListSection('year-{$pastActive->id}', true)", false)
        ->assertSee("planListSection('year-{$pastDone->id}', false)", false)
        ->assertSee('Längst abgeschlossen');
});

it('cloaks only the bodies of sections that start collapsed', function (): void {
    $this->actingAs(user());

    $current = currentIndexYear();
    BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => $current->id, 'organization' => 'Offen']);
    $past = pastIndexYear();
    BudgetPlan::create(['state' => Completed::class, 'fiscal_year_id' => $past->id, 'organization' => 'Zu']);

    $html = $this->get(route('budget-plan.index'))->assertOk()->getContent();

    $sectionOf = function (FiscalYear $year) use ($html): string {
        preg_match("/planListSection\\('year-{$year->id}'.*?<\\/section>/s", (string) $html, $match);

        return $match[0] ?? '';
    };

    // the seeded testing DB holds more years, so look at these two sections only
    expect($sectionOf($past))->toMatch('/aria-expanded="false".*x-show="open"\s+x-cloak.*Zu/s')
        ->and($sectionOf($current))->toMatch('/aria-expanded="true".*x-show="open"\s*>.*Offen/s');
});

it('registers the section component in a nonced script with a per-user storage key', function (): void {
    $user = user();
    $this->actingAs($user);

    $this->get(route('budget-plan.index'))
        ->assertOk()
        ->assertSee("Alpine.data('planListSection'", false)
        ->assertSee("'stufis.plan-list.sections.{$user->id}'", false)
        ->assertSee('<script nonce="', false);
});

it('shows unassigned plans first and open, and hides the section when there are none', function (): void {
    $this->actingAs(user());

    $year = currentIndexYear();
    BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => $year->id, 'organization' => 'Zugeordnet']);

    $this->get(route('budget-plan.index'))
        ->assertOk()
        ->assertDontSee(__('budget-plan.index.orphaned-plans'));

    BudgetPlan::create(['state' => Draft::class, 'organization' => 'Ohne Jahr']);

    $this->get(route('budget-plan.index'))
        ->assertOk()
        ->assertSee("planListSection('orphaned', true)", false)
        ->assertSeeInOrder([__('budget-plan.index.orphaned-plans'), 'Ohne Jahr', $year->label(), 'Zugeordnet']);
});
