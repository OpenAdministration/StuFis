<?php

namespace App\Livewire\BudgetPlan;

use App\Models\BudgetPlan;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Approved;
use App\States\BudgetPlan\BudgetPlanState;
use App\States\BudgetPlan\Resolved;
use App\Support\Budget\AmendmentConflictException;
use Flux\Flux;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\ModelStates\Exceptions\CouldNotPerformTransition;
use Spatie\ModelStates\Validation\ValidStateRule;

/**
 * The state-change dialog of ⚡plan-view.
 *
 * A component of its own for the same reason as MoveItemModal (OP#637): newState is bound .live,
 * because the server decides which optional date fields belong to the picked target state — and
 * as part of ⚡plan-view, every pick re-rendered the whole plan tree behind the dialog. Here a pick
 * renders only this dialog; the page reloads once, after a transition actually happened.
 */
class ChangeStateModal extends Component
{
    #[Locked]
    public int $planId;

    public $newState;

    /**
     * The three meta dates (OP#588), captured only here, with the transition that gives each one
     * its meaning. All optional: a blank value never blocks the transition.
     */
    public $resolution_date;

    public $approval_date;

    public $activation_date;

    /**
     * The state the currently selected $newState resolves to, or null before a selection is made.
     * Drives which of the three optional date fields the state-modal shows (see its blade) —
     * newState is bound wire:model.live so this stays in sync server-side as the user picks,
     * without reaching for JS (CSP forbids inline handlers).
     */
    public function targetState(): ?BudgetPlanState
    {
        if (blank($this->newState)) {
            return null;
        }

        return BudgetPlanState::make($this->newState, $this->plan());
    }

    /**
     * The visible date field(s) depend entirely on the currently selected target state — clear
     * stale input from a previous selection so it can never leak into a different target's branch
     * in changeState().
     */
    public function updatedNewState(): void
    {
        $this->reset('resolution_date', 'approval_date', 'activation_date');
    }

    public function render(): Factory|View
    {
        return view('livewire.budget-plan.change-state-modal', ['plan' => $this->plan()]);
    }

    /**
     * Move the plan along its workflow. Mirrors the project state-change flow:
     * validate the target, authorize the transition, then run it via the state machine.
     */
    public function changeState(): void
    {
        $plan = $this->plan();
        $filtered = $this->validate([
            'newState' => ['required', new ValidStateRule(BudgetPlanState::class)],
            // OP#588: the meta dates offered alongside the target state — all optional, never
            // required to complete the transition
            'resolution_date' => ['nullable', 'date'],
            'approval_date' => ['nullable', 'date'],
            'activation_date' => ['nullable', 'date'],
        ]);
        $newState = BudgetPlanState::make($filtered['newState'], $plan);

        // a backward step (reverting an applied amendment, reactivating a Completed plan) only
        // demotes data, so it is neither gated by the item rules nor asked for dates
        $isForwardStep = $plan->state->isAdvancement($newState);

        // OP#584: the item rules (unique Titelnummer, name, non-negative value) must hold first.
        // Only here, never in the model: the amendment cascades of OP#589 transition directly and
        // must not be blocked by it.
        if ($isForwardStep) {
            try {
                $newState->getValidator()->validate();
            } catch (ValidationException $e) {
                foreach ($e->validator->errors()->all() as $message) {
                    $this->addError('newState', $message);
                }

                return;
            }
        }

        $this->authorize('transition-to', [$plan, $newState]);

        // OP#588: set on $plan rather than update()d, so the transition's own save() writes the
        // date and the new state together
        if ($isForwardStep) {
            if ($newState instanceof Resolved && filled($this->resolution_date)) {
                $plan->resolution_date = $this->resolution_date;
            }
            if ($newState instanceof Approved) {
                if (filled($this->approval_date)) {
                    $plan->approval_date = $this->approval_date;
                }
                // activation_date stays amendment-only (unchanged from before OP#588)
                if ($plan->isAmendment() && filled($this->activation_date)) {
                    $plan->activation_date = $this->activation_date;
                }
            }
            if ($newState instanceof Active && $plan->isAmendment() && $plan->activation_date === null && filled($this->activation_date)) {
                $plan->activation_date = $this->activation_date;
            }
        }

        try {
            $plan->state->transitionTo($newState);
            Flux::toast(__('budget-plan.view.state-changed'), variant: 'success');
            Flux::modal('state-modal')->close();
            $this->reset('newState', 'resolution_date', 'approval_date', 'activation_date');
            // the page behind owns the state badge, the menus and the amendment list
            $this->dispatch('budget-plan-state-changed');
        } catch (AmendmentConflictException $e) {
            // the amendment apply/revert engine aborted the whole transition atomically —
            // the plan's state is unchanged, so surface this as a toast, not a field error
            Flux::toast($e->getMessage(), variant: 'danger');
        } catch (CouldNotPerformTransition $e) {
            $this->addError('newState', $e->getMessage());
        }
    }

    private function plan(): BudgetPlan
    {
        return BudgetPlan::findOrFail($this->planId);
    }
}
