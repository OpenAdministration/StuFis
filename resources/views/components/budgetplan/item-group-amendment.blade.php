@php use App\Models\BudgetItem;use App\Models\BudgetItemChange;use App\Models\Enums\BudgetItemChangeAction;use Illuminate\Support\Collection; @endphp
@props([
    'level' => 0,
    'item',
    'amendmentId',
    /** @var array<int, \Cknow\Money\Money> */
    'values' => [],
    /** @var Collection<int, BudgetItemChange> */
    'changes',
    /** @var bool[] */
    'lastItem' => [],
    /** position in the sibling list, for the move actions */
    'siblingIndex' => 0,
    'siblingCount' => 1,
    /** ids of the tax budgets (own icon, OP#673) */
    'taxBudgetIds' => [],
    /** tax budgets and the groups above them: no conversion (OP#673) */
    'taxProtectedIds' => [],
])

@php
    /** @var BudgetItem $item */
    $change = $changes->get($item->id);
    $isAdded = $item->budget_plan_id === $amendmentId;
    $isDeleted = $change?->action === BudgetItemChangeAction::Delete;
    $isModified = $change?->action === BudgetItemChangeAction::Modify;
    // F1 (OP#581): highlight the CONCRETE changed field, not just the row tint — per-field pairs,
    // so a modify that only touches e.g. `value` doesn't also ring-highlight an untouched `name`.
    $nameChange = $isModified ? $change->fieldChange('name') : null;
    $valueChange = $isModified ? $change->fieldChange('value') : null;
    $isTaxBudget = in_array($item->id, $taxBudgetIds, true);
    $isTaxProtected = in_array($item->id, $taxProtectedIds, true);
@endphp

{{--
    wire:key is set explicitly here (not just at the recursive x-budgetplan.item-group-amendment
    call site below) because a Blade anonymous component only forwards its caller's attributes
    (including :wire:key) onto the root element when the template echoes $attributes somewhere —
    this component never does, so that outer wire:key was silently dropped, leaving Livewire's
    morphdom with no stable per-row identity. That's the root cause of B2 (deleting an unbooked
    base item did nothing visible): without a key, the $isDeleted-driven swap between the
    dropdown-menu and the undo-button (a structurally very different subtree) could get
    morph-patched onto the wrong sibling row instead of the row that was actually deleted.
--}}
<div @class([
        "col-span-8 grid grid-cols-subgrid",
        "opacity-60" => $isDeleted,
    ]) wire:sort:item="{{ $item->id }}" wire:key="budget-item-{{ $item->id }}">
    <div @class([
            "col-span-8 grid grid-cols-subgrid rounded",
            "bg-green-50 dark:bg-green-950/30" => $isAdded && ! $isDeleted,
            "bg-amber-50 dark:bg-amber-950/30" => $isModified && ! $isDeleted,
            "bg-red-50 dark:bg-red-950/20" => $isDeleted,
        ])>
        <div wire:sort:handle @class(["cursor-grab flex items-center justify-end", "my-2"])>
            <x-fas-grip-vertical class="fill-zinc-400 h-5 w-5"/>
            @if($isTaxBudget)
                <flux:icon.receipt-percent variant="solid" class="text-zinc-900 size-5 ml-3" :title="__('budget-plan.edit.tax-budget')"/>
            @elseif($item->isMount())
                <x-fas-link class="fill-indigo-500 w-5 h-5 ml-3"/>
            @elseif($item->is_group)
                <x-fas-wallet class="fill-zinc-600 w-5 h-5 ml-3"/>
            @else
                <x-fas-money-bill class="fill-zinc-400 w-5 h-5 ml-3"/>
            @endif
        </div>
        <div class="col-span-1 my-2">
            @if($isAdded)
                <flux:input wire:model.live.blur="items.{{$item->id}}.short_name" :disabled="$isDeleted"/>
                <flux:error name="items.{{$item->id}}.short_name"/>
            @else
                {{-- F2 (OP#581): the Titelnummer of a base (parent-plan) item is immutable in an
                     amendment — the numbering scheme belongs to the parent plan. --}}
                <flux:input value="{{ $item->short_name }}" readonly variant="filled"/>
            @endif
        </div>
        <div class="col-span-3 my-2 flex items-center gap-2">
            @if($item->isMount())
                {{-- a mount stands in for another plan; its label links to that plan (as in ⚡plan-edit) --}}
                <div class="flex flex-1 h-full items-center px-3 text-sm">
                    @if($item->referencedPlan)
                        <flux:link :href="route('budget-plan.view', $item->referencedPlan->id)">{{ $item->referencedPlan->label() }}</flux:link>
                    @endif
                </div>
            @else
                <flux:input class="flex-1" wire:model.live.blur="items.{{$item->id}}.name" :disabled="$isDeleted"
                            :class:input="$nameChange !== null ? 'ring-2 ring-amber-400 dark:ring-amber-500' : ''"
                            :title="$nameChange !== null ? __('budget-plan.amendment.field-was', ['value' => $nameChange['from']]) : null"/>
            @endif
            @if($isAdded)
                <flux:badge color="green" size="sm">{{ __('budget-plan.amendment.change.add') }}</flux:badge>
            @elseif($isDeleted)
                <flux:badge color="red" size="sm">{{ __('budget-plan.amendment.change.delete') }}</flux:badge>
            @elseif($isModified)
                <flux:badge color="amber" size="sm">{{ __('budget-plan.amendment.change.modify') }}</flux:badge>
            @endif
        </div>
        <div class="col-span-2 flex items-center">
            @if($level > 0)
                <div class="flex items-top h-full">
                    @for($i = 1; $i <= $level; $i++)
                        <div @class([
                            "ml-5",
                            "mr-4" => $i < $level,
                            "h-full border-l-2 border-gray-300" => $i < $level && !($lastItem[$i-1]),
                            "border-l-2 border-gray-300 -mt-2 h-[calc(100%+0.5rem)]" => $i === $level && !($lastItem[$i-1]),
                            "border-l-2 border-gray-300 -mt-2 h-[calc(50%+0.5rem)]" => $i === $level && ($lastItem[$i-1]),
                        ])></div>
                    @endfor
                    <div class="h-1/2 w-4 border-b-2 border-gray-300"></div>
                </div>
            @endif
            @if($item->isMount())
                {{-- mount: read-only rolled-up total of the referenced plan's side --}}
                <flux:input.group class="my-2">
                    <flux:input.group.prefix variant="filled">
                        <x-fas-link class="size-3.5"/>
                    </flux:input.group.prefix>
                    <flux:input readonly variant="filled" value="{{ $values[$item->id]->format() }}"
                                class:input="text-right text-black!"/>
                </flux:input.group>
            @elseif($item->is_group)
                <flux:input.group class="my-2">
                    <flux:input.group.prefix variant="filled">
                        <span>Σ</span>
                    </flux:input.group.prefix>
                    <flux:input readonly variant="filled" value="{{ $values[$item->id]->format() }}"
                                class:input="text-right text-black!"/>
                </flux:input.group>
            @else
                <x-money-input class="my-2 w-full" wire:model.live.blur="items.{{$item->id}}.value" :disabled="$isDeleted"
                               :class:input="$valueChange !== null ? 'text-right ring-2 ring-amber-400 dark:ring-amber-500' : 'text-right'"
                               :title="$valueChange !== null ? __('budget-plan.amendment.field-was', ['value' => \Cknow\Money\Money::EUR((int) $valueChange['from'])->format()]) : null"/>
            @endif
        </div>
        <div class="my-2 flex items-center">
            @if($isDeleted)
                <flux:button size="sm" variant="ghost" icon="arrow-uturn-left"
                             wire:click="undoDelete({{ $item->id }})">
                    {{ __('budget-plan.amendment.undo-delete') }}
                </flux:button>
            @else
                <flux:dropdown>
                    <flux:button variant="ghost" icon="ellipsis-horizontal"
                                 :aria-label="__('budget-plan.edit.more-actions')"/>
                    <flux:menu>
                        @if($item->is_group)
                            {{-- OP#642: on compact screens the two "+" buttons beside the menu move in here --}}
                            <div class="hidden compact:block">
                                <flux:menu.item icon="plus-money-bill" wire:click="addBudget({{ $item->id }})">{{ __('budget-plan.edit.add-budget') }}</flux:menu.item>
                                @if($level < BudgetItem::MAX_DEPTH - 1)
                                    <flux:menu.item icon="plus-wallet" wire:click="addSubGroup({{ $item->id }})">{{ __('budget-plan.edit.add-sub-group') }}</flux:menu.item>
                                @endif
                                <flux:menu.separator/>
                            </div>
                        @endif
                        <flux:menu.submenu :heading="__('budget-plan.edit.transform')" icon="arrows-right-left">
                            @if($isTaxProtected)
                                <x-budgetplan.tax-locked-item :label="$item->is_group ? __('budget-plan.edit.to-budget') : __('budget-plan.edit.to-group')"/>
                                @unless($item->is_group)
                                    <x-budgetplan.tax-locked-item :label="__('budget-plan.edit.to-mount')"/>
                                @endunless
                            @elseif($isAdded)
                                {{-- OP#596: this amendment's own additions convert like in ⚡plan-edit --}}
                                @if($item->isMount())
                                    <flux:menu.item wire:click="convertToBudget({{ $item->id }})">{{ __('budget-plan.edit.to-budget') }}</flux:menu.item>
                                @elseif($item->is_group)
                                    <flux:menu.item wire:click="convertToBudget({{ $item->id }})"
                                                    :disabled="$item->orderedChildren->isNotEmpty()">{{ __('budget-plan.edit.to-budget') }}</flux:menu.item>
                                @else
                                    <flux:menu.item wire:click="convertToGroup({{ $item->id }})"
                                                    :disabled="$level >= BudgetItem::MAX_DEPTH">{{ __('budget-plan.edit.to-group') }}</flux:menu.item>
                                    {{-- arms App\Livewire\BudgetPlan\MountPlanModal --}}
                                    <flux:menu.item x-on:click="$dispatch('mount-plan', { itemId: {{ $item->id }} })">{{ __('budget-plan.edit.to-mount') }}</flux:menu.item>
                                @endif
                            @else
                                {{-- a base title's kind belongs to the agreed parent plan (OP#596) --}}
                                <flux:tooltip :content="__('budget-plan.amendment.kind-only-for-added')">
                                    <div>
                                        <flux:menu.item disabled>{{ __('budget-plan.edit.to-group') }}</flux:menu.item>
                                    </div>
                                </flux:tooltip>
                                <flux:tooltip :content="__('budget-plan.amendment.kind-only-for-added')">
                                    <div>
                                        <flux:menu.item disabled>{{ __('budget-plan.edit.to-mount') }}</flux:menu.item>
                                    </div>
                                </flux:tooltip>
                            @endif
                        </flux:menu.submenu>
                        <flux:menu.submenu :heading="__('budget-plan.edit.move')" icon="arrows-up-down">
                            <x-budgetplan.item-move-actions :item="$item" :sibling-index="$siblingIndex" :sibling-count="$siblingCount"/>
                            <flux:menu.separator/>
                            {{-- OP#637: re-parenting in an amendment awaits a decision on whether it may restructure an agreed plan --}}
                            <flux:tooltip :content="__('budget-plan.amendment.not-changeable-in-amendment')">
                                <div>
                                    <flux:menu.item disabled icon="arrow-turn-down-right">{{ __('budget-plan.edit.move-to') }}</flux:menu.item>
                                </div>
                            </flux:tooltip>
                        </flux:menu.submenu>
                        <flux:menu.submenu :heading="__('budget-plan.edit.copy')" icon="clipboard">
                            <flux:tooltip :content="__('budget-plan.amendment.not-changeable-in-amendment')">
                                <div>
                                    <flux:menu.item disabled>{{ __('budget-plan.edit.duplicate') }}</flux:menu.item>
                                </div>
                            </flux:tooltip>
                            <flux:tooltip :content="__('budget-plan.amendment.not-changeable-in-amendment')">
                                <div>
                                    <flux:menu.item disabled>{{ __('budget-plan.edit.copy-inverse') }}</flux:menu.item>
                                </div>
                            </flux:tooltip>
                        </flux:menu.submenu>
                        <flux:menu.separator/>
                        {{-- OP#638: neither a group with children nor a booked title is disabled here any
                             more — the modal lists the whole subtree and refuses, naming the titles that hold
                             a booking or a project post. The bookings of a group sit on its leaves, so this
                             row could never see them anyway.

                             A plain browser event, not wire:click: the modal is its own Livewire component
                             (OP#638), so arming it must not re-render this editor. It shows itself once it
                             has the subtree — one $dispatch rather than also firing modal-show here, because
                             the CSP Alpine build's parser has no sequence node for two statements. --}}
                        <flux:menu.item variant="danger" icon="trash"
                                        x-on:click="$dispatch('confirm-delete-item', { itemId: {{ $item->id }} })">
                            {{ __('budget-plan.edit.delete') }}
                        </flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
                @if($item->is_group)
                    <span class="compact:hidden">
                        <flux:button icon="plus-money-bill" wire:click="addBudget({{ $item->id }})" variant="ghost"/>
                        @if($level < BudgetItem::MAX_DEPTH - 1)
                            <flux:button icon="plus-wallet" wire:click="addSubGroup({{ $item->id }})" variant="ghost"/>
                        @endif
                    </span>
                @endif
            @endif
        </div>
    </div>
    @if($item->is_group)
        <div class="col-span-8 grid grid-cols-subgrid" wire:sort="sort">
            @foreach($item->orderedChildren as $child)
                <x-budgetplan.item-group-amendment
                    :item="$child"
                    :values="$values"
                    :changes="$changes"
                    :amendment-id="$amendmentId"
                    :level="$level + 1"
                    :last-item="[...$lastItem, $loop->last]"
                    :sibling-index="$loop->index"
                    :sibling-count="$loop->count"
                    :tax-budget-ids="$taxBudgetIds"
                    :tax-protected-ids="$taxProtectedIds"
                />
            @endforeach
        </div>
    @endif
</div>
