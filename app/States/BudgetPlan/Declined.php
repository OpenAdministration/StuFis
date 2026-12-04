<?php

namespace App\States\BudgetPlan;

/**
 * Terminal archive state for a plan the committee did not adopt (OP#589 F7): reachable only from
 * Draft, with no way back — like Completed it is a pure end state, just on the failure side. Not
 * editable and therefore not deletable either (see BudgetPlanState::isEditable()), so the
 * rejected draft stays on record.
 */
class Declined extends BudgetPlanState
{
    public static string $name = 'declined';

    #[\Override]
    public function iconName(): string
    {
        return 'fas-ban';
    }

    #[\Override]
    public function color(): string
    {
        return 'red';
    }

    /**
     * Declining is a verdict on the plan, not a promotion of its data, so it must stay possible
     * whatever state the drafted items are in — no item rules apply on the way in.
     */
    #[\Override]
    public function itemRules(): array
    {
        return [];
    }
}
