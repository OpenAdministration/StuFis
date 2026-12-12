<?php

namespace App\Livewire\BudgetPlan;

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\States\BudgetPlan\Declined;
use Flux\Flux;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "Plan einbinden …" picker of the plan editor: turns a childless item into a mount of another
 * plan's income or expense side.
 *
 * A component of its own for the same reason as MoveItemModal (OP#637): as an action on
 * ⚡plan-edit, opening the picker and every pick in it re-rendered the whole editor tree behind it.
 * Here the row menu arms it with a browser event and the pick is bound deferred, so the editor
 * renders exactly once — after an actual mount, when it is told to reload.
 *
 * ⚡amendment-edit uses it too (OP#596), passing $amendmentId: there only the amendment's own
 * additions can become a mount, and they are written directly like any other change to them.
 * Candidates and the cycle check still run against the parent plan, because that is where the
 * mount ends up once the amendment is applied.
 */
class MountPlanModal extends Component
{
    /** The plan being edited (the parent plan, when this sits in ⚡amendment-edit). */
    #[Locked]
    public int $planId;

    /** The amendment being drafted, when this sits in ⚡amendment-edit; null in the plan editor. */
    #[Locked]
    public ?int $amendmentId = null;

    /** The item being turned into a mount, or null while the picker is disarmed. */
    #[Locked]
    public ?int $itemId = null;

    /** The picked plan to reference. */
    public ?int $referencedPlanId = null;

    /**
     * Armed by the row menu's browser event. The modal itself is opened client-side by the same
     * event (see the blade), so it appears instantly with the skeleton the disarmed state renders.
     */
    #[On('mount-plan')]
    public function arm(int $itemId): void
    {
        $this->authorizeItem($itemId);
        $this->itemId = $itemId;
        $this->referencedPlanId = null;
    }

    /** Wired to the modal's close event, so Abbrechen/Escape/backdrop disarm the server too. */
    public function disarm(): void
    {
        $this->itemId = null;
        $this->referencedPlanId = null;
    }

    public function render(): Factory|View
    {
        return view('livewire.budget-plan.mount-plan-modal', [
            // null renders the skeleton while disarmed
            'candidates' => $this->itemId !== null ? $this->candidates() : null,
        ]);
    }

    public function convertToMount(): void
    {
        if ($this->itemId === null) {
            return;
        }
        // again at write time: the plan may have left its editable state since the picker opened
        $this->authorizeItem($this->itemId);
        $item = BudgetItem::findOrFail($this->itemId);

        // a mount has no children of its own; otherwise it can sit anywhere in the tree
        if ($item->children()->count() > 0) {
            return;
        }
        if ($item->hasBookings()) {
            Flux::toast(__('budget-plan.edit.has-bookings'), variant: 'danger');

            return;
        }

        $referenced = BudgetPlan::find($this->referencedPlanId);
        if ($referenced === null || $referenced->reachesPlan($this->planId)) {
            Flux::toast(__('budget-plan.edit.mount-cycle'), variant: 'danger');

            return;
        }
        // the id comes from the browser: only what the picker offers may be mounted (same fiscal
        // year, no amendment, not Declined — OP#589), not just any plan id
        abort_unless(in_array($referenced->id, array_column($this->candidates(), 'id'), true), 403);

        $item->update(['referenced_plan_id' => $referenced->id, 'is_group' => false]);

        $this->disarm();
        Flux::modal('mount-plan')->close();
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');

        // the editor owns the tree, so it has to reload to show the mount and its rolled-up total
        $this->dispatch('budget-item-mounted');
    }

    /**
     * Other plans in the SAME fiscal year (null matches null) that wouldn't create a reference
     * cycle. Amendments are not mountable — they are drafts that overlay another plan, never a
     * stable target to mount — and neither are Declined plans, which are archived (OP#589).
     *
     * @return list<array{id:int, label:string}>
     */
    private function candidates(): array
    {
        $fiscalYearId = BudgetPlan::findOrFail($this->planId)->fiscal_year_id;

        return BudgetPlan::original()
            ->whereNotState('state', Declined::class)
            ->where('id', '!=', $this->planId)
            ->when(
                $fiscalYearId === null,
                fn ($query) => $query->whereNull('fiscal_year_id'),
                fn ($query) => $query->where('fiscal_year_id', $fiscalYearId),
            )
            ->get()
            ->reject(fn (BudgetPlan $candidate): bool => $candidate->reachesPlan($this->planId))
            ->map(fn (BudgetPlan $candidate): array => ['id' => $candidate->id, 'label' => $candidate->label()])
            ->values()
            ->all();
    }

    /**
     * The item id arrives from the browser, so it is pinned to the plan this picker edits: the user
     * must be allowed to update that plan, it must still be editable, and the item must live on it.
     * In an amendment that is the amendment itself, so a base item can never be mounted from there.
     */
    private function authorizeItem(int $itemId): void
    {
        $editedPlan = BudgetPlan::findOrFail($this->amendmentId ?? $this->planId);
        $this->authorize('update', $editedPlan);
        abort_unless($editedPlan->isEditable(), 403);
        abort_if($this->amendmentId !== null && $editedPlan->parent_plan_id !== $this->planId, 404);
        $item = BudgetItem::whereKey($itemId)->where('budget_plan_id', $editedPlan->id)->first();
        abort_if($item === null, 404);
        // a mounted tax budget would lose its tax link (OP#673); the row menus disable this entry
        abort_if($item->isTaxBudget(), 403);
    }
}
