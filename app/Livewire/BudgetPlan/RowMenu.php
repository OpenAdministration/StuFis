<?php

namespace App\Livewire\BudgetPlan;

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "…" menu of the plan editor's rows, rendered once for the whole tree instead of once per row.
 *
 * Every row used to carry its own full Flux menu (three submenus, a dozen entries, icons, tooltips).
 * That was ~60 % of each row's markup and over half the editor's render time, paid again on every
 * edit because the editor re-renders as a whole. Now a row only has its "…" button: clicking it
 * dispatches row-menu, which arms this component with the item and opens the one shared menu at the
 * button (see the blade). The entries call the editor's actions through $parent, so the editor still
 * owns every write and its re-authorization.
 */
class RowMenu extends Component
{
    /** The plan being edited. */
    #[Locked]
    public int $planId;

    /** The item the menu is open for, or null while disarmed. */
    #[Locked]
    public ?int $itemId = null;

    #[On('row-menu')]
    public function arm(int $itemId): void
    {
        $plan = BudgetPlan::findOrFail($this->planId);
        $this->authorize('update', $plan);
        abort_unless($plan->isEditable(), 403);
        abort_unless(BudgetItem::whereKey($itemId)->where('budget_plan_id', $this->planId)->exists(), 404);

        $this->itemId = $itemId;
    }

    public function render(): Factory|View
    {
        $item = $this->itemId !== null
            ? BudgetItem::where('budget_plan_id', $this->planId)->find($this->itemId)
            : null;

        // null renders the skeleton: disarmed, or the item was deleted meanwhile
        if ($item === null) {
            return view('livewire.budget-plan.row-menu', ['item' => null]);
        }

        $siblingIds = $item->siblingSequence()->pluck('id')->all();

        return view('livewire.budget-plan.row-menu', [
            'item' => $item,
            'level' => $item->nestingDepth(),
            'siblingIndex' => (int) array_search($item->id, $siblingIds, true),
            'siblingCount' => count($siblingIds),
            'hasChildren' => $item->is_group && $item->children()->exists(),
            'isTaxProtected' => $item->containsTaxBudget(),
        ]);
    }
}
