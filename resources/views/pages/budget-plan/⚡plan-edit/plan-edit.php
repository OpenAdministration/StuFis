<?php

use App\Livewire\BudgetPlan\ItemForm;
use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\Models\Legacy\BankAccount;
use App\Models\Setting;
use App\Rules\MoneyRule;
use App\Rules\UniqueBudgetNumberRule;
use App\Support\Budget\BudgetNumberer;
use App\Support\Budget\OpeningBalance;
use App\Support\Budget\TaxBudgetAdder;
use App\Support\Money\SignedMoney;
use Cknow\Money\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layout.app', ['size' => 'lg'])] class extends Component
{
    public $organization;

    public $fiscal_year_id;

    #[Locked]
    #[Url(as: 'plan_id')]
    public $plan_id;

    /** Active tab (in, out, balance), kept in the URL so the view's "Optionen" action can link to the Saldo tab. */
    #[Url]
    public string $tab = 'in';

    /**
     * Whether the plan itself (metadata and titles) may still be changed. Past that point only the
     * Saldo tab's options are, so the editor opens on it with every other tab greyed out.
     */
    #[Locked]
    public bool $editable = true;

    public $refresh = false;

    /** OP#652: the estimated Anfangsbestand as typed (formatted), blank = none */
    public string $estimated_opening_balance = '';

    /** @var list<int> OP#652: Konten/Kassen whose real balance replaces the estimate once the fiscal year has begun */
    public array $bank_account_ids = [];

    /**
     * @var array an array which holds Livewire ItemForm objects.
     *            $items[]
     */
    public $items;

    /**
     * @var array<int, string> formatted effective sum per group id. The readonly sum fields are bound
     *                         to it, so a typed-in value updates them without re-rendering (and re-morphing) the tree.
     */
    #[Locked]
    public array $sums = [];

    /**
     * @var array{in: string, out: string, result: string, negative: bool} the tab badges' totals, bound
     *                                                                       the same way as $sums
     */
    #[Locked]
    public array $totals = ['in' => '', 'out' => '', 'result' => '', 'negative' => false];

    public function mount(int $plan_id): void
    {
        $plan = BudgetPlan::findOrFail($plan_id);

        // an amendment is never edited here — its edits must go through the change-tracking
        // amendment editor, which lets the live parent-plan items stay untouched while drafting
        if ($plan->isAmendment()) {
            $this->redirect(route('budget-plan.view', $plan->id), navigate: true);

            return;
        }

        // F8 (OP#581): once Approved (or beyond), the plan is a stable, agreed-upon document —
        // its titles and metadata are frozen. Only the options of the Saldo tab (OP#652) stay
        // editable, so the editor still opens, but on that tab alone.
        $this->editable = $plan->isEditable();
        $this->authorize($this->editable ? 'update' : 'update-options', $plan);
        if (! $this->editable || ! in_array($this->tab, ['in', 'out', 'balance'], true)) {
            $this->tab = $this->editable ? 'in' : 'balance';
        }

        $this->organization = $plan->organization;
        $this->fiscal_year_id = $plan->fiscal_year_id;
        $this->estimated_opening_balance = $plan->estimated_opening_balance?->format() ?? '';
        $this->bank_account_ids = $plan->bankAccounts()->pluck('konto_type.id')->all();

        $this->loadItems();
    }

    /**
     * (Re)build the array of Livewire ItemForms for every item of the plan.
     * We don't keep the models as public properties, so each item is wrapped in
     * a Form keyed by its id (matching the `items.{id}` bindings in the view).
     */
    private function loadItems(): void
    {
        $this->items = [];

        foreach ($this->query()->without('children')->get() as $item) {
            $form = new ItemForm($this, 'items.'.$item->id);
            $form->setItem($item);
            $this->items[$item->id] = $form;
        }
    }

    public function query(BudgetType|int|null $budget_type = null): Builder
    {
        $query = BudgetItem::with('children')
            ->where('budget_plan_id', $this->plan_id);
        if ($budget_type) {
            $query = $query->where('budget_type', $budget_type);
        }

        return $query->orderBy('position');
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $fiscal_years = FiscalYear::all();

        $all = $this->loadTree();

        // compute every item's effective value once, bottom-up (memoized), instead of
        // re-summing each subtree at every level during render
        $values = $this->computeValues($all);
        [$tax_budget_ids] = $all->taxIds();

        $roots = $all->whereNull('parent_id');
        $rootsFor = fn (BudgetType $type) => $roots
            ->filter(fn (BudgetItem $i): bool => $i->budget_type === $type)
            ->values();

        $plan = BudgetPlan::with('fiscalYear')->findOrFail($this->plan_id);
        [$in_total, $out_total, $planned_result] = $this->syncSums($all, $values, $plan);

        // OP#652: one balance per account — at the fiscal year's start once it has arrived, today before
        $reference_date = OpeningBalance::referenceDate($plan);
        $bank_accounts = OpeningBalance::withBalances(BankAccount::orderBy('id')->get(), $reference_date);
        // OP#653: the planned result always starts from the estimate — the actual Anfangsbestand
        // only enters the view's "Aktuelles Ergebnis"
        $estimate = $plan->estimated_opening_balance ?? Money::EUR(0);

        return [
            'fiscal_years' => $fiscal_years,
            'state_label' => $plan->state->label(),
            'has_fiscal_year' => $plan->fiscal_year_id !== null,
            'fiscal_year_start' => $plan->fiscalYear?->start_date,
            'bank_accounts' => $bank_accounts,
            'reference_date' => $reference_date,
            'selected_balance' => $bank_accounts
                ->filter(fn (array $row): bool => in_array($row['account']->id, array_map(intval(...), $this->bank_account_ids), true))
                ->reduce(fn (Money $sum, array $row): Money => $sum->add($row['balance'] ?? Money::EUR(0)), Money::EUR(0)),
            'estimate' => $estimate,
            'planned_result' => $planned_result,
            'planned_result_text' => SignedMoney::format($planned_result),
            'values' => $values,
            'tax_budget_ids' => $tax_budget_ids,
            'root_items' => [
                'in' => $rootsFor(BudgetType::INCOME),
                'out' => $rootsFor(BudgetType::EXPENSE),
            ],
            'in_total' => $in_total,
            'out_total' => $out_total,
        ];
    }

    /**
     * Load the whole plan in ONE query and assemble the tree in memory, so the recursive blade
     * walks pre-loaded relations instead of lazy-loading `orderedChildren` per node.
     *
     * @return Collection<int, BudgetItem>
     */
    private function loadTree(): Collection
    {
        $all = BudgetItem::where('budget_plan_id', $this->plan_id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        // attach each item's children as the `orderedChildren` relation the view recurses on
        $byParent = $all->groupBy('parent_id');
        foreach ($all as $item) {
            $item->setRelation('orderedChildren', $byParent->get($item->id, collect()));
        }

        // preload referenced plans for any mount items (one query for all of them)
        $refIds = $all->pluck('referenced_plan_id')->filter()->unique();
        $refPlans = $refIds->isNotEmpty()
            ? BudgetPlan::whereIn('id', $refIds)->get()->keyBy('id')
            : collect();
        foreach ($all as $item) {
            if ($item->referenced_plan_id !== null) {
                $item->setRelation('referencedPlan', $refPlans->get($item->referenced_plan_id));
            }
        }

        return $all;
    }

    /**
     * Fill $sums and $totals, the state the group sum fields and the tab badges are bound to.
     *
     * @param  Collection<int, BudgetItem>  $all  all items, with orderedChildren set
     * @param  array<int, Money>  $values  effective value per item id
     * @return array{0: Money, 1: Money, 2: Money} income total, expense total, planned result
     */
    private function syncSums(Collection $all, array $values, BudgetPlan $plan): array
    {
        $this->sums = $all->where('is_group', true)
            ->mapWithKeys(fn (BudgetItem $item): array => [$item->id => $values[$item->id]->format()])
            ->all();

        $roots = $all->whereNull('parent_id');
        $in = $this->sumRoots($roots->where('budget_type', BudgetType::INCOME), $values);
        $out = $this->sumRoots($roots->where('budget_type', BudgetType::EXPENSE), $values);
        // OP#653: the planned result always starts from the estimate
        $result = ($plan->estimated_opening_balance ?? Money::EUR(0))->add($in)->subtract($out);

        $this->totals = [
            'in' => $in->format(),
            'out' => $out->format(),
            'result' => SignedMoney::format($result),
            'negative' => $result->isNegative(),
        ];

        return [$in, $out, $result];
    }

    /**
     * Compute the effective value of every item once, memoized into an [id => Money] map.
     * Groups sum their (already-loaded) children; mounts resolve through the referenced plan
     * (the only branch that still touches the DB, and only for the rare mount item).
     *
     * @param  Collection<int, BudgetItem>  $all  all items, with orderedChildren set
     * @return array<int, Money>
     */
    private function computeValues($all): array
    {
        $map = [];
        $resolve = function (BudgetItem $item) use (&$resolve, &$map): Money {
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

            return $map[$item->id] = $item->value ?? Money::EUR(0);
        };
        foreach ($all as $item) {
            $resolve($item);
        }

        return $map;
    }

    /**
     * @param  Collection<int, BudgetItem>  $roots
     * @param  array<int, Money>  $values
     */
    private function sumRoots($roots, array $values): Money
    {
        $sum = Money::EUR(0);
        foreach ($roots as $root) {
            $sum = $sum->add($values[$root->id]);
        }

        return $sum;
    }

    /**
     * Handle the updated event for an item's property.
     * This method processes changes to item properties and updates the corresponding record in the database.
     * If the updated property is `value`, it triggers a recalculation of the item's and its parents values.
     * After the update, the method refreshes the component state.
     *
     * @param  mixed  $value  The new value for the item's property.
     * @param  string  $property  The property identifier in the format "item_id.property_name".
     */
    public function updatedItems(mixed $value, string $property): void
    {
        [$item_id, $item_prop] = explode('.', $property, 2);
        if (in_array($item_prop, ['short_name', 'name', 'value'])) {
            $item = $this->editableItem((int) $item_id);
            // an error shown from an earlier attempt only disappears with a render
            $clearsError = $this->getErrorBag()->has("items.{$property}");
            if ($item_prop === 'short_name') {
                $this->resetErrorBag("items.{$property}");
                // $this->validate() cannot read values out of the ItemForm objects in $items, so pass it explicitly
                Validator::make(Arr::undot(["items.{$property}" => $value]), ["items.{$property}" => [new UniqueBudgetNumberRule($item->budgetPlan, $item->id)]])->validate();
            }
            $item->update([$item_prop => $value]);
            if ($item_prop === 'value') {
                $this->reSumItemValues($item);
                $all = $this->loadTree();
                $this->syncSums($all, $this->computeValues($all), BudgetPlan::findOrFail($this->plan_id));
            }
            Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
            // nothing in the tree's markup changed: the typed field already shows its value, and the
            // sums and badges follow $sums/$totals. Skipping the render spares re-rendering and
            // re-morphing every row of the tab (~0.8s in the browser at 270 rows). A failed
            // validation above throws before this, so errors still render.
            if (! $clearsError) {
                $this->skipRender();
            }
        }
    }

    /**
     * Recalculate and update the values of parent budget items by summing the values of their child items.
     * This method propagates updates upwards through the hierarchy of budget items, starting from a given leaf item.
     * Each parent's value is recalculated based on the sum of its direct children's values, and the changes are saved to the database.
     *
     * @param  BudgetItem  $leafItem  The leaf budget item from which the upward recalculation begins.
     */
    public function reSumItemValues(BudgetItem $leafItem): void
    {
        foreach ($leafItem->reSumAncestorValues() as $ancestor) {
            // mirror the new sums into the ItemForms the readonly group fields are bound to, so
            // the displayed sums follow a typed-in leaf value without reloading the whole tree
            $this->items[$ancestor->id]->value = $ancestor->value;
        }
    }

    /**
     * Handle the updated event for the specified property.
     * This method is called whenever a property is updated.
     * It updates the corresponding property in the model and saves the changes.
     * Only the meta-data directly in the BudgetPlan Model is updated here.
     *
     * @param  string  $property  The property name that has been updated.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['organization', 'fiscal_year_id'])) {
            // empty optional fields come back as '' (e.g. cleared fiscal-year listbox);
            // store them as null so nullable columns / FKs don't reject the empty string
            $value = $this->$property === '' ? null : $this->$property;
            $plan = $this->editablePlan();
            $plan->update([
                $property => $value,
            ]);
            Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
        }

        if ($property === 'estimated_opening_balance') {
            $plan = BudgetPlan::findOrFail($this->plan_id);
            $this->authorize('update-options', $plan);
            $this->validate(['estimated_opening_balance' => ['nullable', 'string', new MoneyRule]]);
            $estimate = blank($this->estimated_opening_balance)
                ? null
                : MoneyRule::parse($this->estimated_opening_balance);
            $plan->update(['estimated_opening_balance' => $estimate]);
            $this->estimated_opening_balance = $estimate?->format() ?? '';
            Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
        }

        if (str_starts_with($property, 'bank_account_ids')) {
            $plan = BudgetPlan::findOrFail($this->plan_id);
            $this->authorize('update-options', $plan);
            // without a fiscal year there is no cut-off date to read the real balance at
            $ids = $plan->fiscal_year_id === null
                ? []
                : BankAccount::whereIn('id', array_map(intval(...), $this->bank_account_ids))->pluck('id')->all();
            $plan->bankAccounts()->sync($ids);
            $this->bank_account_ids = $ids;
            Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
        }
    }

    /**
     * Move $item_id to index $new_position among its siblings — the index wire:sort reports, and
     * the one the "one position up/down" menu entries send. An index outside the sibling list is
     * refused (OP#644); only the rows that actually moved are written.
     */
    public function sort($item_id, $new_position): void
    {
        $item = $this->editableItem((int) $item_id);

        $siblings = $item->siblingSequence()->get()->moveToIndex($item, (int) $new_position);
        if ($siblings === null) {
            return;
        }

        DB::transaction(static fn () => $siblings->filter->isDirty('position')->each->save());

        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
    }

    public function createFiscalYear(): void
    {
        $this->redirect(route('fiscal-year.create'), navigate: true);
    }

    public function save(): void
    {
        // check if saveable
        // $this->validate();

        $plan = $this->editablePlan();
        // empty optional field comes back as ''; store it as null so the nullable column doesn't reject the empty string
        $plan->update([
            'organization' => $this->organization ?: null,
        ]);

        $this->redirect(route('budget-plan.view', $this->plan_id));
    }

    /**
     * Add the Umsatzsteuer (VAT) group and one title per configured tax rate to this plan, then
     * refresh the tree. Idempotent — re-running only adds what is missing. Gated by the global
     * tax.active setting and the plan-update policy. The button sits on both tabs, but the titles
     * are expenses, so the editor switches to that tab to show them (OP#673).
     */
    public function addTaxBudgets(): void
    {
        $plan = $this->editablePlan();

        if (! Setting::get('tax.active', false)) {
            Flux::toast(__('budget-plan.edit.tax-inactive'), variant: 'warning');

            return;
        }

        $added = resolve(TaxBudgetAdder::class)->add($plan);

        $this->loadItems();
        $this->refresh();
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
        $this->editablePlan();
        $newPos = $this->query($budget_type)->whereNull('parent_id')->max('position') + 1;
        $new_item = BudgetItem::create([
            'parent_id' => null,
            'budget_plan_id' => $this->plan_id,
            'budget_type' => $budget_type,
            'is_group' => true,
            'position' => $newPos,
            // group value is derived from its children (sum); starts at 0 until the
            // child budget below is added — keeps the group == sum(children) invariant
            'value' => Money::EUR(0),
        ]);
        $this->autoNumber($new_item);
        $form = new ItemForm($this, 'items.'.$new_item->id);
        $form->setItem($new_item);
        $this->items[$new_item->id] = $form;

        $this->addBudget($new_item->id);
    }

    /** Add a plain budget line (leaf) at root level — no surrounding group. */
    public function addRootBudget(BudgetType $budget_type): void
    {
        $this->addItem(null, false, budget_type: $budget_type);
    }

    public function addBudget(int $parent_id, float $value = 0.0): void
    {
        $this->addItem($parent_id, false, $value);
    }

    public function addSubGroup(int $parent_id): void
    {
        $this->addItem($parent_id, true);
    }

    private function addItem(?int $parent_id, bool $is_group, BudgetType|float $value = 0.0, ?BudgetType $budget_type = null): void
    {
        $this->editablePlan();
        $parent = $parent_id !== null ? $this->editableItem($parent_id) : null;
        if ($parent instanceof BudgetItem && $parent->is_group === 0) {
            return;
        }

        // guard the depth invariant server-side (the UI only hides the buttons): a group may not
        // go deeper than MAX_DEPTH - 1, a leaf not deeper than MAX_DEPTH
        $newDepth = $parent instanceof BudgetItem ? $parent->nestingDepth() + 1 : 0;
        $maxForKind = $is_group ? BudgetItem::MAX_DEPTH - 1 : BudgetItem::MAX_DEPTH;
        if ($newDepth > $maxForKind) {
            return;
        }

        // root items take their type from the caller; nested items inherit it from the parent
        $budget_type = $parent?->budget_type ?? $budget_type;
        $pos = $parent instanceof BudgetItem
            ? $parent->children()->max('position')
            : $this->query($budget_type)->whereNull('parent_id')->max('position');

        $new_item = BudgetItem::create([
            'parent_id' => $parent_id,
            'budget_plan_id' => $parent?->budget_plan_id ?? $this->plan_id,
            'budget_type' => $budget_type,
            'is_group' => $is_group,
            'position' => $pos + 1,
            'value' => Money::EUR($value, true),
        ]);
        $this->autoNumber($new_item);
        $form = new ItemForm($this, 'items.'.$new_item->id);
        $form->setItem($new_item);
        $this->items[$new_item->id] = $form;
        $this->refresh();
    }

    /** Fill the new item's Titelnummer (short_name) from the surrounding numbering. */
    private function autoNumber(BudgetItem $item): void
    {
        $item->short_name = resolve(BudgetNumberer::class)->next($item);
        $item->save();
    }

    public function convertToGroup(int $item_id): void
    {
        $item = $this->unprotectedItem($item_id);
        if ($item->is_group) {
            return;
        }
        if ($item->hasBookings()) {
            Flux::toast(__('budget-plan.edit.has-bookings'), variant: 'danger');

            return;
        }
        // a group here would force its auto-added child past MAX_DEPTH — refuse (UI also hides this)
        if (! $item->canBecomeGroup()) {
            Flux::toast(__('budget-plan.edit.max-depth'), variant: 'danger');

            return;
        }
        $item->update(['is_group' => true]);
        $this->addBudget($item->id, $item->value->getAmount() / 100);
    }

    public function convertToBudget(int $item_id): void
    {
        $item = $this->unprotectedItem($item_id);

        // un-mount: a mount becomes a plain budget line again
        if ($item->isMount()) {
            $item->update(['referenced_plan_id' => null]);
            $this->refresh();

            return;
        }
        if (! $item->is_group) {
            return;
        }
        if ($item->children()->count() === 0) {
            $item->update(['is_group' => false]);
        }
    }

    public function copyItem(int $item_id): void
    {
        $item = $this->unprotectedItem($item_id);
        $this->copyTree($item, $item->parent_id, $item->budget_type, copyValues: true, nameSuffix: ' - '.__('budget-plan.edit.copy-suffix'));
        $this->loadItems();
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
    }

    /**
     * Mirror a root item (and its subtree) to the opposite budget side, with all
     * values reset to 0. Only roots can be mirrored.
     */
    public function copyInverse(int $item_id): void
    {
        $item = $this->unprotectedItem($item_id);
        if ($item->parent_id !== null) {
            return;
        }
        $this->copyTree($item, null, $item->budget_type->opposite(), copyValues: false);
        $this->loadItems();
        Flux::toast(__('budget-plan.edit.saved'), variant: 'success');
    }

    /**
     * Deep-copy an item and its descendants. $budgetType overrides the type (for the
     * inverse copy); when $copyValues is false every value starts at 0. The new item's
     * Titelnummer is auto-generated, and it is appended after its target siblings.
     */
    private function copyTree(BudgetItem $item, ?int $parent_id, BudgetType $budgetType, bool $copyValues, string $nameSuffix = ''): void
    {
        $newItem = BudgetItem::create([
            'budget_plan_id' => $item->budget_plan_id,
            'budget_type' => $budgetType,
            'is_group' => $item->is_group,
            'parent_id' => $parent_id,
            'value' => $copyValues ? $item->value : Money::EUR(0),
            'position' => $this->nextPosition($item->budget_plan_id, $parent_id, $budgetType),
            'name' => $item->name.$nameSuffix,
        ]);
        $this->autoNumber($newItem);

        foreach ($item->orderedChildren as $child) {
            $this->copyTree($child, $newItem->id, $budgetType, $copyValues);
        }
    }

    /** Position after the last of the target siblings (a parent's children, or the roots of a type). */
    private function nextPosition(int $plan_id, ?int $parent_id, BudgetType $budgetType): int
    {
        $query = BudgetItem::query()->where('budget_plan_id', $plan_id);
        $parent_id !== null
            ? $query->where('parent_id', $parent_id)
            : $query->whereNull('parent_id')->where('budget_type', $budgetType);

        return (int) $query->max('position') + 1;
    }

    /**
     * The delete modal (App\Livewire\BudgetPlan\DeleteSubtreeModal) owns the deletion, but this
     * component owns the tree and the ItemForm array bound to it — so rebuild both. loadItems()
     * also picks up the ancestor sums the modal rewrote.
     */
    #[On('budget-subtree-deleted')]
    public function subtreeDeleted(): void
    {
        $this->loadItems();
        $this->refresh();
    }

    /**
     * Same for the move and mount pickers (App\Livewire\BudgetPlan\MoveItemModal, OP#637, and
     * MountPlanModal): a moved subtree re-summed both chains, a mount brings a new rolled-up total.
     */
    #[On('budget-item-moved')]
    #[On('budget-item-mounted')]
    public function reloadAfterPicker(): void
    {
        $this->loadItems();
        $this->refresh();
    }

    /**
     * The plan, if its titles and metadata may still be changed (Draft/Resolved, officer). Every
     * action that writes them goes through here: the editor also opens for frozen plans now (for
     * the Saldo tab's options), so the page being reachable no longer implies the plan is editable.
     */
    private function editablePlan(): BudgetPlan
    {
        $plan = BudgetPlan::findOrFail($this->plan_id);
        $this->authorize('update', $plan);

        return $plan;
    }

    /** An item of this plan (never another plan's, whatever id the request carries), after editablePlan(). */
    private function editableItem(int $item_id): BudgetItem
    {
        $this->editablePlan();

        return BudgetItem::where('budget_plan_id', $this->plan_id)->findOrFail($item_id);
    }

    /**
     * An item that may be converted or copied: never a tax budget or a group holding one (OP#673).
     * The row menus disable those actions; this refuses a crafted call.
     */
    private function unprotectedItem(int $item_id): BudgetItem
    {
        $item = $this->editableItem($item_id);
        abort_if($item->containsTaxBudget(), 403);

        return $item;
    }

    public function refresh(): void
    {
        $this->refresh = ! $this->refresh;
    }
};
