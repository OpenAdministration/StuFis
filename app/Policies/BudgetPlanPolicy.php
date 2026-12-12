<?php

namespace App\Policies;

use App\Models\BudgetPlan;
use App\Models\User;
use App\States\BudgetPlan\BudgetPlanState;
use Illuminate\Auth\Access\HandlesAuthorization;

class BudgetPlanPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, BudgetPlan $budgetPlan): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('budget-officer', User::class);
    }

    public function update(User $user, BudgetPlan $budgetPlan): bool
    {
        return $user->can('budget-officer', User::class) && $budgetPlan->state->isEditable();
    }

    /**
     * The plan's options (the editor's Saldo tab: Anfangsbestand, Konten/Kassen, OP#652) stay
     * editable in every state — the account selection only matters once the plan is live. An
     * amendment has none of its own; it reads its parent's.
     */
    public function updateOptions(User $user, BudgetPlan $budgetPlan): bool
    {
        return $user->can('budget-officer', User::class) && ! $budgetPlan->isAmendment();
    }

    public function delete(User $user, BudgetPlan $budgetPlan): bool
    {
        return $user->can('budget-officer', User::class) && $budgetPlan->state->isEditable();
    }

    public function transitionTo(User $user, BudgetPlan $budgetPlan, BudgetPlanState $newState): bool
    {
        // the transition must be allowed by the state machine ...
        if (! $budgetPlan->state->canTransitionTo($newState)) {
            return false;
        }

        // an amendment's Active <-> Completed arcs move only in lockstep with the original plan it
        // was applied to (OP#589 F8) — cascaded by CompleteAmendmentsTransition /
        // ReactivateAmendmentsTransition, never walked individually. Its Approved <-> Active arcs
        // (apply/revert) stay individually available; only this cascading arc is refused here.
        if ($budgetPlan->isAmendment() && $budgetPlan->state->isCascadingArc($newState)) {
            return false;
        }

        // once something has been booked on the plan, it must not fall back out of the live range
        // (OP#589 F2) — the bookings would otherwise point at a plan that is no longer in force
        if ($budgetPlan->state->leavesLiveRange($newState) && $budgetPlan->hasBookings()) {
            return false;
        }

        // ... and only budget officers may move a plan along its workflow
        return $user->can('budget-officer', User::class);
    }
}
