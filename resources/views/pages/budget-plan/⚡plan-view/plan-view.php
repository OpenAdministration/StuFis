<?php

use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\TaxBudget;
use App\Models\User;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\Completed;
use App\States\BudgetPlan\Declined;
use App\States\BudgetPlan\Draft;
use App\Support\Budget\AmendmentTree;
use App\Support\Budget\BudgetPlanMeasures;
use App\Support\Budget\OpeningBalance;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layout.app', ['size' => 'lg'])] class extends Component
{
    #[Locked]
    public int $plan_id;

    /** The changed-items-only view of an amendment — the default, and what the page shows first. */
    public const string VIEW_DIFF = 'diff';

    /** The parent plan's whole tree with this amendment's changes marked inside it. */
    public const string VIEW_FULL = 'full';

    /**
     * Which of the two amendment views is showing (ignored entirely on an original plan, whose
     * view is always the full tree). Kept in the URL so a specific view is linkable and survives
     * a reload; any other value falls back to the diff, since this is user-supplied input.
     */
    #[Url(as: 'view', except: self::VIEW_DIFF)]
    public string $amendmentView = self::VIEW_DIFF;

    public function mount(int $plan_id): void
    {
        $this->plan_id = $plan_id;
        $plan = $this->plan();
        $this->authorize('view', $plan);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $plan = $this->plan();

        // the merged tree is only built when it is actually on screen — it reads both plans' items
        // and walks them twice (before/after), which the diff view has no use for
        $tree = $plan->isAmendment() && $this->amendmentView === self::VIEW_FULL
            ? new AmendmentTree($plan)
            : null;

        // annotate() returns the flattened tree with booked/committed Money set per node
        $incomeItems = new BudgetPlanMeasures($plan, BudgetType::INCOME)->annotate();
        $expenseItems = new BudgetPlanMeasures($plan, BudgetType::EXPENSE)->annotate();
        $amendmentTree = $tree instanceof AmendmentTree ? [
            BudgetType::INCOME->slug() => $tree->annotate(BudgetType::INCOME),
            BudgetType::EXPENSE->slug() => $tree->annotate(BudgetType::EXPENSE),
        ] : null;
        // OP#673: tax budgets get their own icon in both tree views
        $shownItemIds = collect([$incomeItems, $expenseItems, ...($amendmentTree ?? [])])->flatten(1)->pluck('id');

        return [
            'plan' => $plan,
            'items' => [
                BudgetType::INCOME->slug() => $incomeItems,
                BudgetType::EXPENSE->slug() => $expenseItems,
            ],
            // summed from the annotated trees, so the cards match the tree's columns; an
            // amendment shows its delta summary instead
            'plan_totals' => $plan->isAmendment() ? null : [
                BudgetType::INCOME->slug() => BudgetPlanMeasures::totalsOf($incomeItems),
                BudgetType::EXPENSE->slug() => BudgetPlanMeasures::totalsOf($expenseItems),
            ],
            // OP#653: the Anfangsbestand of the Haushaltsergebnis card (none for an amendment)
            'opening_balance' => $plan->isAmendment() ? null : new OpeningBalance($plan),
            // an Approved amendment whose scheduled activation_date has passed without the daily
            // stufis:apply-due-amendments run having activated it yet (e.g. its parent plan wasn't
            // Active at the time) — surfaced as a warning callout rather than failing silently
            'amendment_overdue' => $plan->isAmendment()
                && $plan->state instanceof Approved
                && $plan->activation_date !== null
                && $plan->activation_date->isPast(),
            // amendments not yet (or no longer) live-effective — parallel drafts are allowed, so
            // there can be more than one. Only shown on an original plan's own view. A Declined
            // amendment (OP#589 F7) is settled for good, so it is not "open" either.
            'open_amendments' => $plan->isAmendment()
                ? collect()
                : $plan->amendments()->whereNotIn('state', [Active::$name, Completed::$name, Declined::$name])->get(),
            // F4 (OP#589): an amendment may be drafted against an Approved plan as well as an
            // Active one — Approved is already a stable, agreed-upon document, so there's no
            // reason to force waiting for activation first. Keep this in sync with the
            // abort_unless() guard in createAmendment() below.
            'can_create_amendment' => ! $plan->isAmendment()
                && ($plan->state instanceof Active || $plan->state instanceof Approved)
                && Auth::user()?->can('create', BudgetPlan::class),
            // an amendment's own view has two modes (toggled by $amendmentView): the diff — changed
            // items only, from -> to, with reasons — and the full merged tree with those same
            // changes marked in place. Only the selected one is built.
            'amendment_changes' => $plan->isAmendment() && ! $tree instanceof AmendmentTree
                ? $plan->itemChanges()->with('budgetItem')->get()
                : collect(),
            'amendment_tree' => $amendmentTree,
            'tax_budget_ids' => TaxBudget::whereIn('budget_id', $shownItemIds)->pluck('budget_id')->all(),
            'amendment_totals' => $tree instanceof AmendmentTree ? [
                BudgetType::INCOME->slug() => $tree->totals(BudgetType::INCOME),
                BudgetType::EXPENSE->slug() => $tree->totals(BudgetType::EXPENSE),
            ] : null,
            'amendment_change_counts' => $tree instanceof AmendmentTree ? [
                BudgetType::INCOME->slug() => $tree->changeCounts(BudgetType::INCOME),
                BudgetType::EXPENSE->slug() => $tree->changeCounts(BudgetType::EXPENSE),
            ] : null,
            'delta_summary' => $plan->isAmendment() ? $plan->amendmentDeltaSummary() : null,
            // F5 (OP#589): the delete-plan-modal's checklist rows — surfaced here rather than
            // computed inline in the blade so deletePlan()'s server-side guard below reads
            // identically to what the user was shown.
            'user_can_delete_plan' => Auth::user()?->can('budget-officer', User::class) ?? false,
            'plan_deletable' => $plan->isEditable(),
        ];
    }

    /**
     * Draft a new Nachtragshaushaltsplan against this (Active, original) plan and jump straight
     * into its editor. Parallel drafts are allowed, so this never blocks on existing amendments.
     */
    public function createAmendment(): void
    {
        $plan = $this->plan();
        $this->authorize('create', BudgetPlan::class);
        abort_unless(! $plan->isAmendment() && ($plan->state instanceof Active || $plan->state instanceof Approved), 403);

        $amendment = BudgetPlan::create([
            'state' => Draft::class,
            'organization' => $plan->organization,
            'fiscal_year_id' => $plan->fiscal_year_id,
            'parent_plan_id' => $plan->id,
        ]);

        $this->redirect(route('budget-plan.amendment.edit', [$plan->id, $amendment->id]), navigate: true);
    }

    /** The state-change dialog (App\Livewire\BudgetPlan\ChangeStateModal) moved the plan on — re-render with its new state. */
    #[On('budget-plan-state-changed')]
    public function stateChanged(): void {}

    /**
     * Delete the whole plan and its items. Both conditions — budget officer, and a still-editable
     * plan — live in BudgetPlanPolicy::delete(); the checklist rows in delete-plan-modal show the
     * same two conditions separately so a blocked user can see which one fails.
     */
    public function deletePlan(): void
    {
        $plan = $this->plan();
        $this->authorize('delete', $plan);

        DB::transaction(static function () use ($plan): void {
            // budget_item has a self-referencing parent_id FK and a plan FK without cascade;
            // drop the items with checks off, then the plan itself. withoutForeignKeyConstraints()
            // turns the checks back on in a finally, so an exception can't leave them off (OP#666).
            Schema::withoutForeignKeyConstraints(static function () use ($plan): void {
                $plan->budgetItems()->delete();
                $plan->delete();
            });
        });

        Flux::toast(__('budget-plan.view.plan-deleted'), variant: 'success');
        $this->redirect(route('budget-plan.index'), navigate: true);
    }

    private function plan(): BudgetPlan
    {
        return BudgetPlan::findOrFail($this->plan_id);
    }
};
