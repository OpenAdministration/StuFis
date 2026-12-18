@php use App\Models\BudgetItem;use Cknow\Money\Money; @endphp
@props([
    'level' => 0,
    'item',
    /* @var array<int, Money> map of item id => precomputed effective value */
    'values' => [],
    /* @var bool array of booleans, one for each level, indicating if the item is the last one on that level  */
    'lastItem' => [],
    /* @var list<int> ids of the tax budgets (own icon, OP#673) */
    'taxBudgetIds' => [],
])
@php
    $isTaxBudget = in_array($item->id, $taxBudgetIds, true);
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
            <flux:input wire:model.live.blur="items.{{$item->id}}.short_name" :loading="false"/>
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
                <flux:input wire:model.live.blur="items.{{$item->id}}.name" :loading="false"/>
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
                    {{-- bound to the editor's $sums, so a typed-in value below updates it without a re-render --}}
                    <flux:input readonly variant="filled" wire:model="sums.{{ $item->id }}" :loading="false"
                                value="{{ $values[$item->id]->format() }}" class:input="text-right text-black!"/>
                </flux:input.group>
            @else
                {{-- child rows have no prefix; a lone input must NOT sit in an input-group, otherwise
                     the trailing flux:error counts as the last child and strips the input's right rounding --}}
                <x-money-input class="my-2 w-full" wire:model.live.blur="items.{{$item->id}}.value" :disabled="false" :loading="false"/>
            @endif
        </div>
        <div class="my-2">{{-- Action Buttons --}}
            {{-- only the trigger: the menu itself is App\Livewire\BudgetPlan\RowMenu, rendered once for the
                 whole tree (a full menu per row was over half the editor's render time) --}}
            <flux:button variant="ghost" icon="ellipsis-horizontal" :aria-label="__('budget-plan.edit.more-actions')"
                         x-on:click="$dispatch('row-menu', { itemId: {{ $item->id }} })"/>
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
                    :tax-budget-ids="$taxBudgetIds"
                />
            @endforeach
        </div>
    @endif
</div>
