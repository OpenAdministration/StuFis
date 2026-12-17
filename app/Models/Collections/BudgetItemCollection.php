<?php

namespace App\Models\Collections;

use App\Models\BudgetItem;
use App\Models\TaxBudget;
use Staudenmeir\LaravelAdjacencyList\Eloquent\Collection;

/**
 * @extends Collection<int, BudgetItem>
 */
final class BudgetItemCollection extends Collection
{
    /**
     * The tax budgets among these items, and those plus every group above them: the rows whose
     * conversion and copy actions the editors disable (OP#673). Expects the whole tree, so the
     * parent chains can be walked in memory.
     *
     * @return array{0: list<int>, 1: list<int>} [tax budget ids, protected ids]
     */
    public function taxIds(): array
    {
        $taxBudgetIds = TaxBudget::whereIn('budget_id', $this->modelKeys())->pluck('budget_id')->all();
        $parentOf = $this->pluck('parent_id', 'id');

        $protectedIds = [];
        foreach ($taxBudgetIds as $id) {
            for ($current = $id; $current !== null && ! in_array($current, $protectedIds, true); $current = $parentOf->get($current)) {
                $protectedIds[] = $current;
            }
        }

        return [$taxBudgetIds, $protectedIds];
    }

    /**
     * Move $item to $index within this ordered sibling list (see BudgetItem::siblingSequence()) and
     * set every sibling's `position` to match — without saving, so `isDirty('position')` tells
     * which rows actually moved (OP#644).
     *
     * The list's own position values are handed out again in the new order rather than renumbered
     * 0..n-1: positions in a base plan often start at 1, and renumbering would turn every sibling
     * into a change when an amendment only swapped two titles. Duplicate positions have no order to
     * keep, so they fall back to 0..n-1.
     *
     * @return static|null the siblings in their new order; null if $index is outside the list or
     *                     $item already sits there
     */
    public function moveToIndex(BudgetItem $item, int $index): ?static
    {
        $current = $this->values()->search(fn (BudgetItem $sibling): bool => $sibling->id === $item->id);
        $siblings = $this->values()->all();
        if ($current === false || $index < 0 || $index >= count($siblings) || $index === $current) {
            return null;
        }

        $positions = $this->pluck('position')->map(intval(...))->sort()->values();
        if ($positions->duplicates()->isNotEmpty()) {
            $positions = collect(range(0, count($siblings) - 1));
        }

        array_splice($siblings, $index, 0, array_splice($siblings, $current, 1));

        return new self($siblings)->each(function (BudgetItem $sibling, int $i) use ($positions): void {
            $sibling->position = $positions[$i];
        });
    }
}
