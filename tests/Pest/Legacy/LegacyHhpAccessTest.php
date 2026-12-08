<?php

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\States\BudgetPlan\Active;
use Cknow\Money\Money;
use framework\render\HTMLPageRenderer;
use framework\Singleton;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * The legacy HHP pages are superseded by the budget plan module and open to admins only — both on
 * the named Laravel routes and, for every other hhp path the catch-all hands on, in the legacy
 * router (OP#666). Their CSV import is gone entirely.
 */
uses(DatabaseTransactions::class);

beforeEach(function (): void {
    if (class_exists(Singleton::class, false)) {
        new ReflectionProperty(Singleton::class, 'instances')->setValue(null, []);
    }
});

// A legacy error page parks its handler in a static of HTMLPageRenderer. Real requests are separate
// processes, but here it would leak into the next legacy request and render that as an error too.
afterEach(function (): void {
    if (class_exists(HTMLPageRenderer::class, false)) {
        new ReflectionProperty(HTMLPageRenderer::class, 'errorHandler')->setValue(null, null);
    }
});

/** @return array{BudgetPlan, BudgetItem} an active plan in the legacy views with one title */
function legacyHhpPlanWithTitle(): array
{
    $year = FiscalYear::create(['start_date' => '2094-01-01', 'end_date' => '2094-12-31']);
    $plan = BudgetPlan::create(['fiscal_year_id' => $year->id, 'state' => Active::class]);
    $group = BudgetItem::create([
        'budget_plan_id' => $plan->id, 'is_group' => true, 'budget_type' => BudgetType::EXPENSE,
        'position' => 0, 'short_name' => 'A', 'name' => 'Sachkosten', 'value' => Money::EUR(0),
    ]);
    $title = BudgetItem::create([
        'budget_plan_id' => $plan->id, 'parent_id' => $group->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 0, 'short_name' => 'A1', 'name' => 'Material', 'value' => Money::EUR(100, true),
    ]);

    return [$plan, $title];
}

it('shuts finance users out of every legacy HHP page', function (): void {
    [$plan, $title] = legacyHhpPlanWithTitle();
    $this->actingAs(budgetManager());

    foreach ([
        '/hhp',
        "/hhp/$plan->id",
        "/hhp/$plan->id/titel/$title->id",
        "/download/hhp/$plan->id/xlsx",
    ] as $url) {
        $this->get($url)->assertForbidden();
    }
    // served through the catch-all, so the legacy router refuses it: its error page answers 200
    // with the "no permission" message instead of the requested CSV
    $this->get("/export/hhp/$plan->id/csv")
        ->assertDontSee('Titelnummer')
        ->assertHeaderMissing('Content-Disposition');
});

it('still shows the legacy HHP pages to admins, without the removed import', function (): void {
    $this->actingAs(adminUser());

    // (a single plan, /hhp/{id}, is not rendered here: its legacy money query needs the
    // non-strict SQL mode of the production connection, the testing connection is strict)
    $this->get('/hhp')->assertOk()->assertDontSee('Neu Importieren');
    $this->get('/hhp/import')->assertNotFound();
});

it('sends the legacy title short link to the modern title view', function (): void {
    [$plan, $title] = legacyHhpPlanWithTitle();
    $this->actingAs(budgetManager());

    $this->get("/titel/$title->id")
        ->assertRedirect(route('budget-plan.item.view', ['plan_id' => $plan->id, 'item_id' => $title->id]));
});

it('answers an unknown legacy path with a 404, not a 500', function (): void {
    // the legacy error page used to choke on stack frames without a file, and the catch-all route
    // had no breadcrumb for the 404 page outside production
    $this->actingAs(adminUser());

    $this->get('/hhp/gibt-es-nicht')->assertNotFound();
    $this->get('/projekt/1/gibt-es-nicht')->assertNotFound();
});
