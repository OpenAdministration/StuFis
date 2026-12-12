<?php

use App\Models\BudgetPlan;
use App\Models\FiscalYear;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Draft;
use framework\Singleton;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

/**
 * The legacy HHP selector (Renderer::renderHHPSelector, used by /konto, booking history and
 * instruct, and the menu) picks a plan when the URL names none: the newest Active one, else the
 * newest Completed one, else the newest plan of any state — before that last fallback a
 * database without a live or finished plan crashed with "Undefined array key hhp-id".
 * The legacy page sits HTML-escaped in the embed's srcdoc, hence the escaped assertions.
 */
uses(DatabaseTransactions::class);

beforeEach(function (): void {
    if (class_exists(Singleton::class, false)) {
        new ReflectionProperty(Singleton::class, 'instances')->setValue(null, []);
    }
    $this->actingAs(cashOfficer());
});

function selectorPlan(string $start, string $end, string $state): BudgetPlan
{
    $year = FiscalYear::create(['start_date' => $start, 'end_date' => $end]);

    return BudgetPlan::create(['fiscal_year_id' => $year->id, 'state' => $state]);
}

it('falls back to the newest plan when no plan is active or completed', function (): void {
    DB::table('budget_plan')->update(['state' => 'draft']);
    $newest = selectorPlan('2098-04-01', '2099-03-31', Draft::class);

    $this->get('/konto')
        ->assertOk()
        ->assertSee('value="'.$newest->id.'" selected');
});

it('still prefers the newest active plan over a newer draft', function (): void {
    DB::table('budget_plan')->update(['state' => 'draft']);
    $active = selectorPlan('2096-04-01', '2097-03-31', Active::class);
    selectorPlan('2098-04-01', '2099-03-31', Draft::class);

    $this->get('/konto')
        ->assertOk()
        ->assertSee('value="'.$active->id.'" selected');
});
