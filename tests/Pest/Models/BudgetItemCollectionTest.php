<?php

use App\Models\BudgetItem;
use App\Models\Collections\BudgetItemCollection;

/** @param  array<int, int>  $positions  id => position, in list order */
function siblingList(array $positions): BudgetItemCollection
{
    return new BudgetItemCollection(collect($positions)->map(function (int $position, int $id): BudgetItem {
        $item = new BudgetItem(['position' => $position]);
        $item->id = $id;
        $item->syncOriginal();

        return $item;
    })->values()->all());
}

it('hands the existing positions out again in the new order (OP#644)', function (): void {
    $siblings = siblingList([1 => 1, 2 => 2, 3 => 3]);

    $moved = $siblings->moveToIndex($siblings[0], 1);

    expect($moved->pluck('position', 'id')->all())->toBe([2 => 1, 1 => 2, 3 => 3])
        ->and($moved->filter->isDirty('position')->pluck('id')->all())->toBe([2, 1]);
});

it('renumbers 0..n-1 when positions are duplicated (OP#644)', function (): void {
    $siblings = siblingList([1 => 0, 2 => 0, 3 => 0]);

    $moved = $siblings->moveToIndex($siblings[2], 0);

    expect($moved->pluck('position', 'id')->all())->toBe([3 => 0, 1 => 1, 2 => 2]);
});

it('returns null for a target outside the list or the current index (OP#644)', function (int $index): void {
    $siblings = siblingList([1 => 0, 2 => 1]);

    expect($siblings->moveToIndex($siblings[0], $index))->toBeNull();
})->with([-1, 0, 2]);
