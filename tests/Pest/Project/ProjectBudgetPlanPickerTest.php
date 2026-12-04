<?php

use App\Models\BudgetPlan;
use App\Models\FiscalYear;
use App\Models\Project;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Declined;
use App\States\BudgetPlan\Draft;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

/**
 * OP#589: the plan a project belongs to is an original plan that was not Declined. Amendments
 * overlay their parent and are never a project's plan; a Declined plan is archived. A project
 * already assigned to a plan that is declined afterwards keeps it selectable.
 */
uses(DatabaseTransactions::class);

/** An Active original plan plus, created after it (so with higher ids), an amendment and a Declined plan.
 * @return array<int, mixed> */
function pickerPlans(): array
{
    $fiscalYear = FiscalYear::create(['start_date' => now()->startOfYear(), 'end_date' => now()->endOfYear()]);
    $plan = BudgetPlan::create(['state' => Active::class, 'fiscal_year_id' => $fiscalYear->id]);
    $amendment = BudgetPlan::create(['state' => Draft::class, 'fiscal_year_id' => $fiscalYear->id, 'parent_plan_id' => $plan->id]);
    $declined = BudgetPlan::create(['state' => Declined::class, 'fiscal_year_id' => $fiscalYear->id]);

    return [$plan, $amendment, $declined];
}

beforeEach(function (): void {
    $this->actingAs(user());
});

it('offers neither amendments nor Declined plans to a new project', function (): void {
    [$plan, $amendment, $declined] = pickerPlans();

    $ids = Livewire::test('pages::project.edit-project')->viewData('budgetPlans')->pluck('id');

    expect($ids)->toContain($plan->id)
        ->not->toContain($amendment->id)
        ->not->toContain($declined->id);
});

it('defaults a new project to the newest assignable plan, not a later amendment or Declined plan', function (): void {
    [$plan] = pickerPlans();

    Livewire::test('pages::project.edit-project')->assertSet('budget_plan_id', $plan->id);
});

it('refuses an amendment or a Declined plan sent as the project plan', function (string $which): void {
    [$plan, $amendment, $declined] = pickerPlans();
    $project = Project::factory()->by(user())->create(['budget_plan_id' => $plan->id]);

    Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->set('budget_plan_id', $which === 'amendment' ? $amendment->id : $declined->id)
        ->call('saveAs', 'draft')
        ->assertHasErrors('budget_plan_id');
})->with(['amendment', 'declined']);

it('keeps a plan that was declined after the project was assigned to it', function (): void {
    [, , $declined] = pickerPlans();
    $project = Project::factory()->by(user())->create(['budget_plan_id' => $declined->id]);

    $component = Livewire::test('pages::project.edit-project', ['project_id' => $project->id]);
    expect($component->viewData('budgetPlans')->pluck('id'))->toContain($declined->id);

    $component->call('saveAs', 'draft')->assertHasNoErrors('budget_plan_id');
});

it('lets a redraft reuse the organization name of a Declined plan', function (): void {
    $fiscalYear = FiscalYear::create(['start_date' => now()->startOfYear(), 'end_date' => now()->endOfYear()]);
    BudgetPlan::create(['state' => Declined::class, 'fiscal_year_id' => $fiscalYear->id, 'organization' => 'StuRa']);

    expect(BudgetPlan::organizationTaken('StuRa', $fiscalYear->id))->toBeFalse()
        ->and(BudgetPlan::resolveOrganization('StuRa', $fiscalYear->id))->toBe('StuRa');
});
