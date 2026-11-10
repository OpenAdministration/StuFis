<?php

namespace App\Livewire\BudgetPlan;

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use Flux\Flux;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "Verschieben nach …" picker of the plan editor (OP#637): re-parents an item, its subtree
 * included, under another group of its side or to the top level.
 *
 * A component of its own for the same reason as DeleteSubtreeModal: as an action on ⚡plan-edit,
 * opening the picker and every pick in it re-rendered the whole editor tree behind it. Here the
 * row menu arms it with a browser event and the pick is bound deferred, so the editor renders
 * exactly once — after an actual move, when it is told to reload.
 *
 * Plan editor only: whether an amendment may restructure an agreed plan is still open.
 */
class MoveItemModal extends Component
{
    /** The plan being edited. */
    #[Locked]
    public int $planId;

    /** The item being moved, or null while the picker is disarmed. */
    #[Locked]
    public ?int $itemId = null;

    /** The picked group id, 'root' for the top level, or null while nothing is picked. */
    public ?string $target = null;

    /**
     * Armed by the row menu's browser event. The modal itself is opened client-side by the same
     * event (see the blade), so it appears instantly with the skeleton the disarmed state renders.
     */
    #[On('move-item')]
    public function arm(int $itemId): void
    {
        $this->authorizeItem($itemId);
        $this->itemId = $itemId;
        $this->target = null;
    }

    /** Wired to the modal's close event, so Abbrechen/Escape/backdrop disarm the server too. */
    public function disarm(): void
    {
        $this->itemId = null;
        $this->target = null;
    }

    public function render(): Factory|View
    {
        $item = $this->itemId !== null ? BudgetItem::find($this->itemId) : null;

        return view('livewire.budget-plan.move-item-modal', [
            // null renders the skeleton: disarmed, or the item was deleted meanwhile
            'candidates' => $item !== null ? $this->targets($item) : null,
        ]);
    }

    /**
     * Append the item to the picked group's children (or the roots of its side), re-pack both
     * sibling lists and re-sum both ancestor chains, all in one transaction. The Titelnummer stays
     * as it is — renumbering is left to the user.
     */
    public function moveItem(): void
    {
        if ($this->itemId === null || $this->target === null) {
            return;
        }
        // again at write time: the plan may have left its editable state since the picker opened
        $this->authorizeItem($this->itemId);

        $item = BudgetItem::findOrFail($this->itemId);
        $target = $this->target === 'root'
            ? null
            : BudgetItem::where('budget_plan_id', $this->planId)->findOrFail((int) $this->target);

        $refusal = $this->refusal($item, $target);
        if ($refusal !== null) {
            Flux::toast(__($refusal), variant: 'danger');

            return;
        }

        DB::transaction(function () use ($item, $target): void {
            $formerParent = $item->parent;
            $formerSiblings = $item->siblingSequence()->get()->reject(fn (BudgetItem $sibling): bool => $sibling->id === $item->id);

            $item->parent_id = $target?->id;
            $item->position = $this->nextPosition($item, $target);
            $item->save();
            $item->setRelation('parent', $target);

            $formerSiblings->values()->each(fn (BudgetItem $sibling, int $position) => $sibling->update(['position' => $position]));
            $item->normalizeSiblingPositions();

            // the former chain first: where the chains share ancestors, the new chain's pass then
            // re-sums them from children that already include the moved subtree
            $formerParent?->reSumValueAndAncestors();
            $item->reSumAncestorValues();
        });

        $this->disarm();
        Flux::modal('move-item')->close();
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');

        // the editor owns the tree and the ItemForm array bound to it, so it has to reload
        $this->dispatch('budget-item-moved');
    }

    /**
     * Why $item may not go under $target (null = top level), as a lang key — or null if it may.
     * The picker only offers fitting targets; this is the server-side guard behind it.
     */
    private function refusal(BudgetItem $item, ?BudgetItem $target): ?string
    {
        if ($target?->id === $item->parent_id) {
            return 'budget-plan.edit.move-unchanged';
        }
        if ($target instanceof BudgetItem) {
            if (! $target->is_group) {
                return 'budget-plan.edit.move-not-a-group';
            }
            if ($target->budget_type !== $item->budget_type) {
                return 'budget-plan.edit.move-other-side';
            }
            if ($item->descendantsAndSelf()->whereKey($target->id)->exists()) {
                return 'budget-plan.edit.move-into-own-subtree';
            }
        }
        $newDepth = $target instanceof BudgetItem ? $target->nestingDepth() + 1 : 0;
        if ($newDepth + $item->nestingLevelsNeeded() > BudgetItem::MAX_DEPTH) {
            return 'budget-plan.edit.move-max-depth';
        }

        return null;
    }

    /**
     * The picker's options, in tree order: the top level (unless the item already sits there) and
     * every group on the item's side. Its own subtree is left out; the current parent and groups
     * too deep for the subtree stay visible, but disabled. Two queries: the item's subtree, which
     * yields both the exclusions and the room it needs, and the groups of its side.
     *
     * @return list<array{id:int|string, label:string, depth:int, disabled:bool}>
     */
    private function targets(BudgetItem $item): array
    {
        $ownSubtree = $item->descendantsAndSelf()->get();
        $excluded = $ownSubtree->pluck('id')->all();
        $levelsNeeded = $item->nestingLevelsNeeded($ownSubtree);
        // a group only ever hangs below another group, so the groups alone form a complete tree
        $groupsByParent = BudgetItem::where('budget_plan_id', $this->planId)
            ->where('budget_type', $item->budget_type)
            ->where('is_group', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'short_name', 'name'])
            ->groupBy(fn (BudgetItem $group): string => (string) $group->parent_id);

        $targets = [];
        if ($item->parent_id !== null) {
            $targets[] = ['id' => 'root', 'label' => __('budget-plan.edit.move-to-root'), 'depth' => 0, 'disabled' => false];
        }
        $walk = function (?int $parentId, int $depth) use (&$walk, &$targets, $groupsByParent, $excluded, $levelsNeeded, $item): void {
            foreach ($groupsByParent->get((string) $parentId, []) as $group) {
                if (in_array($group->id, $excluded, true)) {
                    continue;
                }
                $targets[] = [
                    'id' => $group->id,
                    'label' => trim("{$group->short_name} {$group->name}"),
                    'depth' => $depth,
                    'disabled' => $group->id === $item->parent_id || $depth + 1 + $levelsNeeded > BudgetItem::MAX_DEPTH,
                ];
                $walk($group->id, $depth + 1);
            }
        };
        $walk(null, 0);

        return $targets;
    }

    /** Position after the last of the target siblings (a group's children, or the roots of the item's side). */
    private function nextPosition(BudgetItem $item, ?BudgetItem $target): int
    {
        $query = BudgetItem::query()->where('budget_plan_id', $this->planId);
        $target instanceof BudgetItem
            ? $query->where('parent_id', $target->id)
            : $query->whereNull('parent_id')->where('budget_type', $item->budget_type);

        return (int) $query->max('position') + 1;
    }

    /**
     * The item id arrives from the browser, so it is pinned to the plan this picker edits: the user
     * must be allowed to update that plan, it must still be editable, and the item must live on it.
     */
    private function authorizeItem(int $itemId): void
    {
        $plan = BudgetPlan::findOrFail($this->planId);
        $this->authorize('update', $plan);
        abort_unless($plan->isEditable(), 403);
        abort_unless(BudgetItem::whereKey($itemId)->where('budget_plan_id', $this->planId)->exists(), 404);
    }
}
