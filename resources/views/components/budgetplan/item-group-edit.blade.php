@php use App\Models\BudgetItem;use Cknow\Money\Money; @endphp
@props([
    'level' => 0,
    'item',
    /* @var array<int, Money> map of item id => precomputed effective value */
    'values' => [],
    /* @var bool array of booleans, one for each level, indicating if the item is the last one on that level  */
    'lastItem' => [],
    /* @var int position in the sibling list, for the move actions */
    'siblingIndex' => 0,
    'siblingCount' => 1,
    /* @var list<int> ids of the tax budgets (own icon, OP#673) */
    'taxBudgetIds' => [],
    /* @var list<int> tax budgets and the groups above them: no conversion, no copy (OP#673) */
    'taxProtectedIds' => [],
])
@php
    $isTaxBudget = in_array($item->id, $taxBudgetIds, true);
    $isTaxProtected = in_array($item->id, $taxProtectedIds, true);
@endphp

{{-- wire:key sits on the root itself: an anonymous component drops a caller's :wire:key, because
     $attributes is never echoed. Without it morphdom patches rows by position and can leave a
     deleted branch's rows behind (OP#638), the same defect a15ef253 fixed in the Nachtrag editor. --}}
<div @class([
        "col-span-8 grid grid-cols-subgrid",
    ]) wire:sort:item="{{ $item->id }}" wire:key="budget-item-{{ $item->id }}">
    <div @class(["col-span-8 grid grid-cols-subgrid",
            //"py-2" => $item->is_group,
            //"rounded" => $item->is_group,
            //"bg-zinc-300 my-2" => $item->is_group,
        ])>
        <div wire:sort:handle @class([
                "cursor-grab flex items-center justify-end",
                "my-2"
            ])>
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
            <flux:input wire:model.live.blur="items.{{$item->id}}.short_name"/>
            <flux:error name="items.{{$item->id}}.short_name"/>
        </div>
        <div class="col-span-3 my-2">
            @if($item->isMount())
                {{-- a mount stands in for another plan; its label links to that plan --}}
                <div class="flex h-full items-center px-3 text-sm">
                    @if($item->referencedPlan)
                        <flux:link
                            :href="route('budget-plan.view', $item->referencedPlan->id)">{{ $item->referencedPlan->label() }}</flux:link>
                    @endif
                </div>
            @else
                <flux:input wire:model.live.blur="items.{{$item->id}}.name"/>
            @endif
        </div>
        <div class="col-span-2 flex items-center">
            @if($level > 0)
                <div class="flex items-top h-full">
                    @for($i = 1; $i <= $level; $i++)
                        <!-- vertical line: ancestor pass-through, or the immediate connector
                             (extended up ~half a row so it reaches the parent box in the row above) -->
                        <div @class([
                            "ml-5",
                            "mr-4" => $i < $level,
                            // ancestor pass-through line (continues full height through this row)
                            "h-full border-l-2 border-gray-300" => $i < $level && !($lastItem[$i-1]),
                            // immediate connector, this item is NOT last: full height + reach up to the parent box's bottom edge
                            "border-l-2 border-gray-300 -mt-2 h-[calc(100%+0.5rem)]" => $i === $level && !($lastItem[$i-1]),
                            // immediate connector, this item IS last: stop at the middle (the elbow) + reach up to the parent box's bottom edge
                            "border-l-2 border-gray-300 -mt-2 h-[calc(50%+0.5rem)]" => $i === $level && ($lastItem[$i-1]),
                        ])></div>
                    @endfor
                    <!-- horizontal line -->
                    <div class="h-1/2 w-4 border-b-2 border-gray-300"></div>
                </div>
            @endif
            @if($item->isMount())
                {{-- mount: read-only rolled-up total of the referenced plan's side (derived).
                     Styled like a group sum, but with a link prefix instead of Σ. --}}
                <flux:input.group class="my-2">
                    <flux:input.group.prefix variant="filled">
                        <x-fas-link class="size-3.5"/>
                    </flux:input.group.prefix>
                    <flux:input readonly variant="filled" value="{{ $values[$item->id]->format() }}"
                                class:input="text-right text-black!"/>
                </flux:input.group>
            @elseif($item->is_group)
                {{-- group rows use an input-group so the Σ prefix welds onto the (readonly) sum.
                     Shown live via effectiveValue so a nested mount's derived total rolls up. --}}
                <flux:input.group class="my-2">
                    <flux:input.group.prefix variant="filled">
                        <span>Σ</span>
                    </flux:input.group.prefix>
                    <flux:input readonly variant="filled" value="{{ $values[$item->id]->format() }}"
                                class:input="text-right text-black!"/>
                </flux:input.group>
            @else
                {{-- child rows have no prefix; a lone input must NOT sit in an input-group, otherwise
                     the trailing flux:error counts as the last child and strips the input's right rounding --}}
                <x-money-input class="my-2 w-full" wire:model.live.blur="items.{{$item->id}}.value" :disabled="false"/>
            @endif
        </div>
        <div class="my-2">{{-- Action Buttons --}}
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
                        @elseif($item->isMount())
                            <flux:menu.item
                                wire:click="convertToBudget({{$item->id}})">{{ __('budget-plan.edit.to-budget') }}</flux:menu.item>
                        @elseif($item->is_group)
                            <flux:menu.item wire:click="convertToBudget({{$item->id}})"
                                            :disabled="$item->orderedChildren->isNotEmpty()">{{ __('budget-plan.edit.to-budget') }}</flux:menu.item>
                        @else
                            {{-- disabled past the max nesting depth: a group here would push its child too deep --}}
                            <flux:menu.item wire:click="convertToGroup({{$item->id}})"
                                            :disabled="$level >= \App\Models\BudgetItem::MAX_DEPTH">{{ __('budget-plan.edit.to-group') }}</flux:menu.item>
                            {{-- arms App\Livewire\BudgetPlan\MountPlanModal --}}
                            <flux:menu.item x-on:click="$dispatch('mount-plan', { itemId: {{ $item->id }} })">{{ __('budget-plan.edit.to-mount') }}</flux:menu.item>
                        @endif
                    </flux:menu.submenu>
                    <flux:menu.submenu :heading="__('budget-plan.edit.move')" icon="arrows-up-down">
                        <x-budgetplan.item-move-actions :item="$item" :sibling-index="$siblingIndex" :sibling-count="$siblingCount"/>
                        <flux:menu.separator/>
                        {{-- OP#637: dragging stays within one level; re-parenting goes through
                             App\Livewire\BudgetPlan\MoveItemModal --}}
                        <flux:menu.item icon="arrow-turn-down-right"
                                        x-on:click="$dispatch('move-item', { itemId: {{ $item->id }} })">{{ __('budget-plan.edit.move-to') }}</flux:menu.item>
                    </flux:menu.submenu>
                    <flux:menu.submenu :heading="__('budget-plan.edit.copy')" icon="clipboard">
                        @if($isTaxProtected)
                            <x-budgetplan.tax-locked-item :label="__('budget-plan.edit.duplicate')"/>
                            <x-budgetplan.tax-locked-item :label="__('budget-plan.edit.copy-inverse')"/>
                        @else
                            <flux:menu.item wire:click="copyItem({{ $item->id }})">{{ __('budget-plan.edit.duplicate') }}</flux:menu.item>
                            <flux:menu.item wire:click="copyInverse({{ $item->id }})" :disabled="!is_null($item->parent_id)">
                                {{ __('budget-plan.edit.copy-inverse') }}
                            </flux:menu.item>
                        @endif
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
                        <flux:button icon="plus-wallet" wire:click="addSubGroup({{ $item->id }})"
                                     variant="ghost"/> {{-- subtle or ghost --}}
                    @endif
                </span>
            @endif
        </div>
    </div>
    @if($item->is_group)
        <div @class([
                    "col-span-8 grid grid-cols-subgrid",
                    //"border-zinc-300 ",
                    //"border-l-12" => $level === 0,
                    //"border-l-16" => $level === 1,
                    //"border-l-24" => $level === 2,
                    //"border-l-28" => $level === 3,
                ]) wire:sort="sort">
            @foreach($item->orderedChildren as $child)
                <x-budgetplan.item-group-edit
                    :item="$child"
                    :values="$values"
                    :level="$level +1"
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
