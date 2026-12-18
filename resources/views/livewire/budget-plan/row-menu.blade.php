@php use App\Models\BudgetItem; @endphp
{{-- The one "…" menu of the plan editor (App\Livewire\BudgetPlan\RowMenu). A row's button dispatches
     row-menu: the component's #[On] listener arms it with the item, and budgetRowMenu below opens
     the menu at that button straight away, showing a skeleton until the entries for this item arrive.

     flux:context is Flux's right-click menu: it opens at the coordinates of a contextmenu event on its
     trigger. Here the trigger is an invisible span that only ever receives the synthetic event fired
     for the clicked button, so right-clicking the editor keeps the browser's own menu. --}}
<div>
    {{-- Full JS in a nonced script, since the CSP Alpine build cannot parse it in an attribute (same
         mechanism as budgetCollapse in ⚡plan-view). Registered on alpine:init, or right away when
         wire:navigate brings the editor in after Alpine is already up. --}}
    <script @cspNonce>
        {
            const registerBudgetRowMenu = () => {
                window.Alpine.data('budgetRowMenu', () => ({
                    /** the item the menu was last opened for; entries show once the server has armed it */
                    pending: null,

                    get ready() {
                        return this.pending !== null && this.$wire.itemId === this.pending;
                    },

                    open(event) {
                        this.pending = event.detail.itemId;
                        const rect = event.target.getBoundingClientRect();
                        const trigger = this.$refs.trigger;
                        // next frame: opened inside the click that dispatched row-menu, the popover's
                        // outside-click handling would see that same click and close it again
                        requestAnimationFrame(() => trigger.dispatchEvent(new MouseEvent('contextmenu', {
                            bubbles: true,
                            cancelable: true,
                            clientX: rect.left,
                            clientY: rect.bottom,
                        })));
                    },
                }));
            };

            window.Alpine
                ? registerBudgetRowMenu()
                : document.addEventListener('alpine:init', registerBudgetRowMenu);
        }
    </script>
    <div x-data="budgetRowMenu" x-on:row-menu.window="open">
        <flux:context>
            <span x-ref="trigger" class="fixed size-0" aria-hidden="true"></span>
            <flux:menu>
                <div x-show="! ready" class="flex w-44 flex-col gap-2 p-2" data-row-menu-skeleton>
                    <div class="h-5 animate-pulse rounded bg-zinc-200 dark:bg-zinc-600"></div>
                    <div class="h-5 animate-pulse rounded bg-zinc-200 dark:bg-zinc-600"></div>
                    <div class="h-5 animate-pulse rounded bg-zinc-200 dark:bg-zinc-600"></div>
                </div>
                @if($item !== null)
                    <div x-show="ready" wire:key="row-menu-{{ $item->id }}">
                        @if($item->is_group)
                            {{-- OP#642: on compact screens the two "+" buttons beside the menu move in here --}}
                            <div class="hidden compact:block">
                                <flux:menu.item icon="plus-money-bill" wire:click="$parent.addBudget({{ $item->id }})">{{ __('budget-plan.edit.add-budget') }}</flux:menu.item>
                                @if($level < BudgetItem::MAX_DEPTH - 1)
                                    <flux:menu.item icon="plus-wallet" wire:click="$parent.addSubGroup({{ $item->id }})">{{ __('budget-plan.edit.add-sub-group') }}</flux:menu.item>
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
                                <flux:menu.item wire:click="$parent.convertToBudget({{ $item->id }})">{{ __('budget-plan.edit.to-budget') }}</flux:menu.item>
                            @elseif($item->is_group)
                                <flux:menu.item wire:click="$parent.convertToBudget({{ $item->id }})"
                                                :disabled="$hasChildren">{{ __('budget-plan.edit.to-budget') }}</flux:menu.item>
                            @else
                                {{-- disabled past the max nesting depth: a group here would push its child too deep --}}
                                <flux:menu.item wire:click="$parent.convertToGroup({{ $item->id }})"
                                                :disabled="$level >= BudgetItem::MAX_DEPTH">{{ __('budget-plan.edit.to-group') }}</flux:menu.item>
                                {{-- arms App\Livewire\BudgetPlan\MountPlanModal --}}
                                <flux:menu.item x-on:click="$dispatch('mount-plan', { itemId: {{ $item->id }} })">{{ __('budget-plan.edit.to-mount') }}</flux:menu.item>
                            @endif
                        </flux:menu.submenu>
                        <flux:menu.submenu :heading="__('budget-plan.edit.move')" icon="arrows-up-down">
                            <x-budgetplan.item-move-actions :item="$item" :sibling-index="$siblingIndex" :sibling-count="$siblingCount" action="$parent.sort"/>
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
                                <flux:menu.item wire:click="$parent.copyItem({{ $item->id }})">{{ __('budget-plan.edit.duplicate') }}</flux:menu.item>
                                <flux:menu.item wire:click="$parent.copyInverse({{ $item->id }})" :disabled="! is_null($item->parent_id)">
                                    {{ __('budget-plan.edit.copy-inverse') }}
                                </flux:menu.item>
                            @endif
                        </flux:menu.submenu>
                        <flux:menu.separator/>
                        {{-- OP#638: neither a group with children nor a booked title is disabled here — the
                             modal (App\Livewire\BudgetPlan\DeleteSubtreeModal) lists the whole subtree and
                             refuses, naming the titles that hold a booking or a project post. A plain browser
                             event, so arming the modal does not re-render the editor. --}}
                        <flux:menu.item variant="danger" icon="trash"
                                        x-on:click="$dispatch('confirm-delete-item', { itemId: {{ $item->id }} })">
                            {{ __('budget-plan.edit.delete') }}
                        </flux:menu.item>
                    </div>
                @endif
            </flux:menu>
        </flux:context>
    </div>
</div>
