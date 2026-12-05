<?php

use App\Models\BudgetPlan;
use App\Models\FiscalYear;
use App\States\BudgetPlan\Active;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layout.app', ['size' => 'lg'])] class extends Component
{
    /**
     * Overview of all budget plans: one collapsible section per fiscal year, plans as cards with
     * their amendments inside (OP#585). Which sections start open is decided here
     * (defaultOpenSections()); opening and closing them, and remembering that per browser, is
     * client-side Alpine in the blade.
     */
    public function mount(): void
    {
        Gate::authorize('viewAny', BudgetPlan::class);
    }

    /**
     * @return array{years: Collection<int, FiscalYear>, orphaned_plans: Collection<int, BudgetPlan>, default_open: array<string, bool>}
     */
    public function with(): array
    {
        return [
            'years' => $this->years,
            'orphaned_plans' => $this->orphanedPlans,
            'default_open' => $this->defaultOpenSections(),
        ];
    }

    /** @return Collection<int, FiscalYear> */
    #[Computed]
    public function years(): Collection
    {
        return FiscalYear::with('budgetPlans.amendments')->orderByDesc('start_date')->get();
    }

    /** @return Collection<int, BudgetPlan> */
    #[Computed]
    public function orphanedPlans(): Collection
    {
        return BudgetPlan::original()->doesntHave('fiscalYear')->with('amendments')->get();
    }

    /**
     * Every section on the page with whether it starts open: a fiscal year that has not ended yet
     * (current and future ones) or that still holds an Active plan; the unassigned plans always.
     *
     * @return array<string, bool>
     */
    private function defaultOpenSections(): array
    {
        $defaults = [];

        if ($this->orphanedPlans->isNotEmpty()) {
            $defaults['orphaned'] = true;
        }

        foreach ($this->years as $year) {
            $defaults['year-'.$year->id] = $year->end_date->gte(today())
                || $year->budgetPlans->contains(fn (BudgetPlan $plan): bool => $plan->state instanceof Active);
        }

        return $defaults;
    }
};
