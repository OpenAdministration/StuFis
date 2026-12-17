<?php

use App\Livewire\BudgetPlan\ItemForm;
use App\Models\BudgetItem;
use App\Models\BudgetItemChange;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetItemChangeAction;
use App\Models\Enums\BudgetType;
use App\Models\Setting;
use App\Rules\UniqueBudgetNumberRule;
use App\Support\Budget\BudgetNumberer;
use App\Support\Budget\TaxBudgetAdder;
use App\Support\Editor\EditorHtml;
use App\Support\Money\DefaultMoneyFormater;
use Cknow\Money\Money;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The amendment editor — OP#581. Renders the PARENT plan's item tree
 * merged with this amendment's overlay (see App\Models\BudgetItemChange / App\Support\Budget\
 * AmendmentApplier for the change-set design) and lets the user draft modify/add/delete changes
 * against it. The live parent-plan items are never written to directly here — every edit against
 * a base (parent-plan) item is recorded as a `modify` BudgetItemChange row instead; only items
 * this amendment itself created (`budget_plan_id` = the amendment) are written to directly, same
 * as a normal draft plan.
 *
 * Mirrors ⚡plan-edit's structure/conventions (the `items` ItemForm array, `updatedItems()`,
 * `sort()`) — see that component for the baseline this overlays.
 */
new #[Layout('layout.app', ['size' => 'lg'])] class extends Component
{
    #[Locked]
    public int $plan_id;

    #[Locked]
    public int $amendment_id;

    public $name;

    public $justification;

    /** @var array<int, string> budget_item_change.id => reason, bound to the reasons step */
    public array $reasonInputs = [];

    /**
     * OP#586: the editor is a two-step form instead of tabs in tabs — 1 drafts the titles, 2 the
     * reasons. Kept in the URL so a reload or a shared link lands on the same step.
     */
    #[Url]
    public int $step = 1;

    /** Open side of the titles step (in, out); the tax action switches to "out", where its titles land (OP#673). */
    public string $tab = 'in';

    /** The change whose reason the reasons step currently edits; null picks the first open one. */
    public ?int $selectedChangeId = null;

    /** @var array<int, ItemForm> keyed by budget_item.id (base AND own-addition items) */
    public $items = [];

    public function mount(int $plan_id, int $amendment_id): void
    {
        $amendment = BudgetPlan::findOrFail($amendment_id);
        $this->authorize('update', $amendment);

        abort_unless($amendment->parent_plan_id === $plan_id, 404);

        // the editor is only available while the amendment is still a draft — once it has moved
        // on in its own workflow, plan-view's diff view is the read-only place to look at it. Goes
        // through the model's isEditable() (BudgetPlan::isEditable() folds in this amendment-only
        // Draft-only rule) rather than re-checking the state directly.
        if (! $amendment->isEditable()) {
            $this->redirect(route('budget-plan.view', $amendment->id), navigate: true);

            return;
        }

        $this->plan_id = $plan_id;
        $this->amendment_id = $amendment_id;
        $this->name = $amendment->name;
        $this->justification = $amendment->justification;
        $this->reasonInputs = $amendment->itemChanges()->pluck('reason', 'id')->all();
        $this->step = $this->clampStep($this->step);

        $this->loadItems();
    }

    public function goToStep(int $step): void
    {
        $this->step = $this->clampStep($step);
        if ($this->step === 2) {
            // step 1 may have added or dropped change rows since mount()
            $this->reasonInputs = $this->amendment()->itemChanges()->pluck('reason', 'id')->all();
        }
    }

    private function clampStep(int $step): int
    {
        return max(1, min(2, $step));
    }

    public function selectChange(int $changeId): void
    {
        $this->selectedChangeId = $changeId;
    }

    /** Step to the neighbouring change in list order ($direction -1/+1), wrapping around. */
    public function selectSiblingChange(int $direction): void
    {
        $ids = $this->orderedChanges()->pluck('id')->values();
        if ($ids->isEmpty()) {
            return;
        }
        $index = (int) $ids->search($this->selectedChange($this->orderedChanges())?->id);
        $this->selectedChangeId = $ids[($index + $direction + $ids->count()) % $ids->count()];
    }

    /** Jump to the next change after the selected one that has no reason yet, wrapping around. */
    public function selectNextOpenChange(): void
    {
        $ordered = $this->orderedChanges();
        $index = $ordered->search(fn (BudgetItemChange $change): bool => $change->id === $this->selectedChange($ordered)?->id);
        $index = $index === false ? -1 : $index;
        $rotated = $ordered->slice($index + 1)->concat($ordered->take($index + 1));

        $next = $rotated->first(fn (BudgetItemChange $change): bool => blank($change->reason));
        if ($next !== null) {
            $this->selectedChangeId = $next->id;
        }
    }

    /**
     * This amendment's change rows in the order the reasons step lists them: income before
     * expense, then by Titelnummer — the same order a reader finds them in the titles step.
     * Each row carries its item as the `budgetItem` relation.
     *
     * @return Collection<int, BudgetItemChange>
     */
    private function orderedChanges(): Collection
    {
        $items = $this->allItems()->keyBy('id');

        return BudgetItemChange::where('budget_plan_id', $this->amendment_id)->get()
            ->each(fn (BudgetItemChange $change) => $change->setRelation('budgetItem', $items->get($change->budget_item_id)))
            ->filter(fn (BudgetItemChange $change): bool => $change->budgetItem !== null)
            // INCOME is 1 and EXPENSE -1, so descending by type value puts income first
            ->sort(fn (BudgetItemChange $a, BudgetItemChange $b): int => $b->budgetItem->budget_type->value <=> $a->budgetItem->budget_type->value
                ?: strnatcmp((string) $a->budgetItem->short_name, (string) $b->budgetItem->short_name))
            ->values();
    }

    /**
     * The change being edited: the explicitly selected one if it still exists, else the first one
     * without a reason, else the first one at all.
     *
     * @param  Collection<int, BudgetItemChange>  $ordered
     */
    private function selectedChange(Collection $ordered): ?BudgetItemChange
    {
        return $ordered->firstWhere('id', $this->selectedChangeId)
            ?? $ordered->first(fn (BudgetItemChange $change): bool => blank($change->reason))
            ?? $ordered->first();
    }

    private function amendment(): BudgetPlan
    {
        return BudgetPlan::findOrFail($this->amendment_id);
    }

    /**
     * The amendment, re-authorized for every write: Livewire actions and updated* hooks are
     * callable directly with crafted payloads, so mount()'s checks alone don't protect them, and a
     * tab left open must stop writing once the amendment has left Draft.
     */
    private function editableAmendment(): BudgetPlan
    {
        $amendment = $this->amendment();
        $this->authorize('update', $amendment);
        abort_unless($amendment->parent_plan_id === $this->plan_id, 404);
        abort_unless($amendment->isEditable(), 403);

        return $amendment;
    }

    /** A base (parent-plan) item or one of this amendment's own additions — never another plan's. */
    private function overlayItem(int $itemId): BudgetItem
    {
        return BudgetItem::whereIn('budget_plan_id', [$this->plan_id, $this->amendment_id])->findOrFail($itemId);
    }

    /**
     * One of this amendment's own additions. Changing a title's kind (group/budget/mount) is only
     * allowed for those (OP#596): they are written directly and cannot carry bookings, while a
     * base item's kind is part of the agreed parent plan.
     */
    private function ownAddition(int $itemId): BudgetItem
    {
        $item = $this->overlayItem($itemId);
        abort_unless($item->budget_plan_id === $this->amendment_id, 403);

        return $item;
    }

    /** This amendment's change rows, keyed by the budget_item_id they touch. */
    private function changesByItem(): Collection
    {
        return BudgetItemChange::where('budget_plan_id', $this->amendment_id)->get()->keyBy('budget_item_id');
    }

    /** The merged forest: the parent plan's own items plus this amendment's own additions. */
    private function allItems(): Collection
    {
        return BudgetItem::whereIn('budget_plan_id', [$this->plan_id, $this->amendment_id])
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * (Re)build the ItemForm array the blade binds inputs to. Base items are pre-filled with
     * their EFFECTIVE (overlay `to`, when a modify change touches the field) values, so the input
     * shows the drafted value while the underlying row is untouched.
     */
    private function loadItems(): void
    {
        $this->items = [];
        $changes = $this->changesByItem();

        foreach ($this->allItems() as $item) {
            $form = new ItemForm($this, 'items.'.$item->id);
            $form->setItem($item);

            $change = $changes->get($item->id);
            if ($change !== null && $change->action === BudgetItemChangeAction::Modify) {
                if (($pair = $change->fieldChange('value')) !== null) {
                    $form->value = Money::EUR((int) $pair['to']);
                }
                if (($pair = $change->fieldChange('name')) !== null) {
                    $form->name = $pair['to'];
                }
                // no short_name overlay here — F2 (OP#581) made short_name immutable for base
                // items, so a modify change row can never carry it
            }

            $this->items[$item->id] = $form;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $all = $this->allItems();
        $changes = $this->changesByItem();

        $byParent = $all->groupBy('parent_id');
        foreach ($all as $item) {
            $item->setRelation('orderedChildren', $this->sortByEffectivePosition($byParent->get($item->id, collect()), $changes));
        }

        // preload referenced plans for any mount items (one query for all of them), as ⚡plan-edit does
        $refIds = $all->pluck('referenced_plan_id')->filter()->unique();
        $refPlans = $refIds->isNotEmpty() ? BudgetPlan::whereIn('id', $refIds)->get()->keyBy('id') : collect();
        foreach ($all->filter->isMount() as $item) {
            $item->setRelation('referencedPlan', $refPlans->get($item->referenced_plan_id));
        }

        $values = $this->computeValues($all, $changes);
        [$tax_budget_ids, $tax_protected_ids] = $all->taxIds();

        $roots = $all->whereNull('parent_id');
        $rootsFor = fn (BudgetType $type): Collection => $this->sortByEffectivePosition(
            $roots->filter(fn (BudgetItem $i): bool => $i->budget_type === $type),
            $changes,
        );

        return [
            'parentPlan' => BudgetPlan::findOrFail($this->plan_id),
            'amendment' => $this->amendment(),
            'root_items' => ['in' => $rootsFor(BudgetType::INCOME), 'out' => $rootsFor(BudgetType::EXPENSE)],
            'values' => $values,
            'tax_budget_ids' => $tax_budget_ids,
            'tax_protected_ids' => $tax_protected_ids,
            'changes' => $changes,
            'delta_summary' => $this->amendment()->amendmentDeltaSummary(),
            // OP#586: per-side change counts for the titles step's tabs, and the stepper's progress
            'change_counts' => collect(BudgetType::cases())->mapWithKeys(fn (BudgetType $type): array => [
                $type->slug() => $changes->filter(fn (BudgetItemChange $change): bool => $all->firstWhere('id', $change->budget_item_id)?->budget_type === $type)->count(),
            ])->all(),
            'reasoned_count' => $changes->filter(fn (BudgetItemChange $change): bool => filled($change->reason))->count(),
            ...$this->reasonsStepData(),
        ];
    }

    /**
     * The list and the selected change for the reasons step — only queried while it is shown.
     *
     * @return array{ordered_changes: Collection<int, BudgetItemChange>, selected_change: ?BudgetItemChange}
     */
    private function reasonsStepData(): array
    {
        if ($this->step !== 2) {
            return ['ordered_changes' => collect(), 'selected_change' => null];
        }
        $ordered = $this->orderedChanges();

        return ['ordered_changes' => $ordered, 'selected_change' => $this->selectedChange($ordered)];
    }

    /**
     * Effective value of every item, memoized — a group sums its (effective) children live, a
     * leaf uses the overlay `to` value when this amendment modifies it, otherwise its stored
     * value. Mirrors ⚡plan-edit's computeValues(), plus the overlay lookup.
     *
     * @param  Collection<int, BudgetItem>  $all
     * @param  Collection<int, BudgetItemChange>  $changes
     * @return array<int, Money>
     */
    private function computeValues(Collection $all, Collection $changes): array
    {
        $map = [];
        $resolve = function (BudgetItem $item) use (&$resolve, &$map, $changes): Money {
            if (isset($map[$item->id])) {
                return $map[$item->id];
            }
            if ($item->isMount()) {
                return $map[$item->id] = $item->effectiveValue();
            }
            if ($item->is_group) {
                $sum = Money::EUR(0);
                foreach ($item->orderedChildren as $child) {
                    $sum = $sum->add($resolve($child));
                }

                return $map[$item->id] = $sum;
            }

            $change = $changes->get($item->id);
            if ($change !== null && $change->action === BudgetItemChangeAction::Modify && ($pair = $change->fieldChange('value')) !== null) {
                return $map[$item->id] = Money::EUR((int) $pair['to']);
            }

            return $map[$item->id] = $item->value ?? Money::EUR(0);
        };
        foreach ($all as $item) {
            $resolve($item);
        }

        return $map;
    }

    /**
     * The value BudgetItem::$field currently effectively holds, considering this amendment's overlay.
     *
     * @param  Collection<int, BudgetItemChange>  $changes  keyed by budget_item_id, see changesByItem()
     */
    private function effectiveField(BudgetItem $item, string $field, Collection $changes): mixed
    {
        $change = $changes->get($item->id);
        if ($change !== null && $change->action === BudgetItemChangeAction::Modify && ($pair = $change->fieldChange($field)) !== null) {
            return $pair['to'];
        }

        return $item->getAttribute($field);
    }

    /**
     * Write $field := $value on $itemId — directly for this amendment's own additions, as a
     * modify change row for base (parent-plan) items. `short_name` (Titelnummer) is immutable
     * for base items (F2, OP#581): the numbering scheme is the parent plan's, and letting an
     * amendment silently renumber it would drift out of sync the moment the amendment applies or
     * is abandoned. The blade also renders the input readonly for base items — this is defense
     * in depth for direct component calls that bypass the UI.
     */
    private function setField(int $itemId, string $field, mixed $value): void
    {
        $item = $this->overlayItem($itemId);
        if ($item->budget_plan_id === $this->amendment_id) {
            $item->update([$field => $value]);

            return;
        }
        if ($field === 'short_name') {
            return;
        }
        $this->recordModify($item, $field, $value);
    }

    /**
     * Upsert a `modify` change row for $field on the base item $item. Storage form: `value` as
     * integer cents (Money-safe canonical form, matches AmendmentApplier), `position`/`parent_id`
     * as int, everything else as a string. When the new value equals the base (live) value, the
     * field is dropped again — and the whole row once it has no fields left, so a fully-undone
     * edit leaves no trace.
     */
    private function recordModify(BudgetItem $item, string $field, mixed $value): void
    {
        $live = $this->normalize($field, $item->getAttribute($field));
        $new = $this->normalize($field, $value);

        $change = BudgetItemChange::firstOrNew([
            'budget_plan_id' => $this->amendment_id,
            'budget_item_id' => $item->id,
        ]);
        if (! $change->exists) {
            $change->action = BudgetItemChangeAction::Modify;
        }
        if ($change->action !== BudgetItemChangeAction::Modify) {
            return; // e.g. marked for deletion — the UI disables field edits on that row
        }

        $changes = $change->diff ?? [];
        if ($new === $live) {
            unset($changes[$field]);
        } else {
            $changes[$field] = ['from' => $changes[$field]['from'] ?? $live, 'to' => $new];
        }

        if ($changes === []) {
            if ($change->exists) {
                $change->delete();
            }

            return;
        }
        $change->diff = $changes;
        $change->save();
    }

    private function normalize(string $field, mixed $value): mixed
    {
        if ($field === 'value') {
            // In practice MoneySynth already hydrates the wire value into a Money instance before
            // updatedItems() sees it, but defend against any other caller passing a raw
            // euro-decimal/formatted string (e.g. "300", "300,50", "1.500,00", "152,05 €") instead
            // of hand-rolling a cents cast — that would silently misread euros as cents.
            if ($value instanceof Money) {
                return (int) $value->getAmount();
            }

            return (int) (new DefaultMoneyFormater)->inverse((string) $value)->getAmount();
        }
        if ($field === 'position' || $field === 'parent_id') {
            return $value === null ? null : (int) $value;
        }

        return (string) ($value ?? '');
    }

    public function updatedItems(mixed $value, string $property): void
    {
        $this->editableAmendment();

        [$itemId, $prop] = explode('.', $property, 2);
        if (! in_array($prop, ['short_name', 'name', 'value'], true)) {
            return;
        }

        if ($prop === 'short_name') {
            $this->resetErrorBag("items.{$property}");
            // $this->validate() cannot read values out of the ItemForm objects in $items, so pass it explicitly
            Validator::make(Arr::undot(["items.{$property}" => $value]), ["items.{$property}" => [new UniqueBudgetNumberRule($this->amendment(), (int) $itemId)]])->validate();
        }

        $this->setField((int) $itemId, $prop, $value);
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
        $this->loadItems();
    }

    public function updatedName(): void
    {
        $this->editableAmendment()->update(['name' => $this->name ?: null]);
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
    }

    public function updatedJustification(): void
    {
        $amendment = $this->editableAmendment();
        $this->validate(['justification' => ['nullable', 'string']]);

        $amendment->update(['justification' => $this->richTextOrNull($this->justification)]);
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
    }

    /** @param  array<int, string>  $value */
    public function updatedReasonInputs(mixed $value, string $property): void
    {
        // Livewire's updated{Property} hook passes only the path AFTER the first dot, so for the
        // top-level array property "reasonInputs.{change_id}" $property IS just "{change_id}"
        // (no dot left to split on) — mirrors updatedItems()'s handling of "items.{id}.field".
        $this->editableAmendment();

        $changeId = $property;
        $this->validate(['reasonInputs.'.$changeId => ['nullable', 'string']]);

        BudgetItemChange::whereKey($changeId)->where('budget_plan_id', $this->amendment_id)
            ->update(['reason' => $this->richTextOrNull($this->reasonInputs[$changeId])]);
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
    }

    /**
     * Both justification fields are rich text from flux:editor (OP#600), cleaned by EditorHtml
     * (OP#668), and stay optional (OP#581). A cleared editor still submits markup such as
     * "<p></p>", so anything without visible text is stored as null — otherwise `filled()` in the
     * views would render an empty "Begründung" block.
     */
    private function richTextOrNull(?string $html): ?string
    {
        $html = (new EditorHtml)->clean($html);
        $visibleText = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim($visibleText, " \t\n\r\0\x0B\u{00A0}") === '' ? null : $html;
    }

    /**
     * Move $item_id to index $new_position among its siblings (base items AND this amendment's own
     * additions), ordered by their effective positions. Mirrors ⚡plan-edit's sort() — an index
     * outside the sibling list is refused (OP#644) — but every moved base item's position is
     * recorded as a modify change instead of written live.
     */
    public function sort($item_id, $new_position): void
    {
        $this->editableAmendment();

        $item = $this->overlayItem((int) $item_id);

        // start from the effective positions as the "unchanged" state, so isDirty() below means
        // "moved by this sort" rather than "differs from the base plan"
        $changes = $this->changesByItem();
        $siblings = $this->sortByEffectivePosition($item->siblingSequence([$this->plan_id, $this->amendment_id])->get(), $changes)
            ->each(function (BudgetItem $sibling) use ($changes): void {
                $sibling->position = (int) $this->effectiveField($sibling, 'position', $changes);
                $sibling->syncOriginalAttribute('position');
            })
            ->moveToIndex($item, (int) $new_position);
        if ($siblings === null) {
            return;
        }

        DB::transaction(function () use ($siblings): void {
            foreach ($siblings->filter->isDirty('position') as $sibling) {
                $this->setField($sibling->id, 'position', $sibling->position);
            }
        });

        $this->loadItems();
    }

    /**
     * Order $items by their effective position — a drafted reorder lives only in the overlay, so
     * sorting by the stored column would show the base plan's order instead.
     *
     * @param  Collection<int, BudgetItem>  $items
     * @param  Collection<int, BudgetItemChange>  $changes  keyed by budget_item_id
     * @return Collection<int, BudgetItem>
     */
    private function sortByEffectivePosition(Collection $items, Collection $changes): Collection
    {
        return $items->sortBy(fn (BudgetItem $item): int => (int) $this->effectiveField($item, 'position', $changes))->values();
    }

    /**
     * Draft the Umsatzsteuer titles still missing from the parent plan as this amendment's own
     * additions (OP#673): they reach the parent plan, tax links included, when it is applied.
     */
    public function addTaxBudgets(): void
    {
        $amendment = $this->editableAmendment();

        if (! Setting::get('tax.active', false)) {
            Flux::toast(__('budget-plan.edit.tax-inactive'), variant: 'warning');

            return;
        }

        $added = resolve(TaxBudgetAdder::class)->add($amendment);

        $this->loadItems();
        $this->tab = BudgetType::EXPENSE->slug();

        Flux::toast(
            $added > 0
                ? __('budget-plan.edit.tax-added', ['count' => $added])
                : __('budget-plan.edit.tax-exists'),
            variant: $added > 0 ? 'success' : 'warning',
        );
    }

    public function addGroup(BudgetType $budget_type): void
    {
        $newItem = $this->addItem(null, true, $budget_type);
        if ($newItem instanceof BudgetItem) {
            $this->addBudget($newItem->id);
        }
    }

    public function addRootBudget(BudgetType $budget_type): void
    {
        $this->addItem(null, false, $budget_type);
    }

    public function addBudget(int $parent_id): void
    {
        $this->addItem($parent_id, false);
    }

    public function addSubGroup(int $parent_id): void
    {
        $this->addItem($parent_id, true);
    }

    /**
     * Turn one of this amendment's own budget lines into a group (OP#596). Mirrors ⚡plan-edit's
     * convertToGroup(): the line's value moves onto an auto-added first child, so the group's sum
     * stays the same.
     */
    public function convertToGroup(int $item_id): void
    {
        $this->editableAmendment();
        $item = $this->ownAddition($item_id);
        abort_if($item->containsTaxBudget(), 403);
        if ($item->is_group || $item->isMount()) {
            return;
        }
        // a group here would force its auto-added child past MAX_DEPTH — refuse (UI also disables this)
        if (! $item->canBecomeGroup()) {
            Flux::toast(__('budget-plan.edit.max-depth'), variant: 'danger');

            return;
        }

        $value = $item->value ?? Money::EUR(0);
        $item->update(['is_group' => true, 'value' => Money::EUR(0)]);
        $this->addItem($item->id, false, value: $value);
    }

    /**
     * Turn one of this amendment's own groups (once empty) or mounts back into a plain budget line
     * (OP#596). Mirrors ⚡plan-edit's convertToBudget().
     */
    public function convertToBudget(int $item_id): void
    {
        $this->editableAmendment();
        $item = $this->ownAddition($item_id);
        abort_if($item->containsTaxBudget(), 403);

        if ($item->isMount()) {
            $item->update(['referenced_plan_id' => null]);
        } elseif ($item->is_group && ! $item->children()->exists()) {
            $item->update(['is_group' => false]);
        }

        $this->loadItems();
    }

    /** MountPlanModal turned one of this amendment's own additions into a mount. */
    #[On('budget-item-mounted')]
    public function itemMounted(): void
    {
        $this->loadItems();
    }

    private function addItem(?int $parent_id, bool $is_group, ?BudgetType $budget_type = null, ?Money $value = null): ?BudgetItem
    {
        $this->editableAmendment();

        $parent = $parent_id !== null ? $this->overlayItem($parent_id) : null;

        $newDepth = $parent instanceof BudgetItem ? $parent->nestingDepth() + 1 : 0;
        $maxForKind = $is_group ? BudgetItem::MAX_DEPTH - 1 : BudgetItem::MAX_DEPTH;
        if ($newDepth > $maxForKind) {
            return null; // guards the depth invariant server-side — the UI already hides the button here
        }

        $budget_type ??= $parent?->budget_type;
        $pos = $parent instanceof BudgetItem
            ? (int) (BudgetItem::where('parent_id', $parent_id)
                ->whereIn('budget_plan_id', [$this->plan_id, $this->amendment_id])->max('position') ?? -1)
            : (int) (BudgetItem::whereNull('parent_id')->where('budget_type', $budget_type)
                ->whereIn('budget_plan_id', [$this->plan_id, $this->amendment_id])->max('position') ?? -1);

        $newItem = BudgetItem::create([
            'budget_plan_id' => $this->amendment_id,
            'parent_id' => $parent_id,
            'budget_type' => $budget_type,
            'is_group' => $is_group,
            'position' => $pos + 1,
            'value' => $value ?? Money::EUR(0),
        ]);
        $newItem->short_name = resolve(BudgetNumberer::class)->next($newItem);
        $newItem->save();

        BudgetItemChange::create([
            'budget_plan_id' => $this->amendment_id,
            'budget_item_id' => $newItem->id,
            'action' => BudgetItemChangeAction::Add,
        ]);

        $this->loadItems();

        return $newItem;
    }

    /**
     * The delete modal (App\Livewire\BudgetPlan\DeleteSubtreeModal) drafts the change rows; this
     * component owns the merged tree and the ItemForm array over it, so both get rebuilt.
     */
    #[On('budget-subtree-deleted')]
    public function subtreeDeleted(): void
    {
        $this->loadItems();
    }

    /** Undo a pending deletion of a base item — simply drops its `delete` change row. */
    public function undoDelete(int $item_id): void
    {
        $this->editableAmendment();

        BudgetItemChange::where('budget_plan_id', $this->amendment_id)
            ->where('budget_item_id', $item_id)
            ->where('action', BudgetItemChangeAction::Delete)
            ->delete();

        $this->loadItems();
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
    }
};
