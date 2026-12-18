@props(['item', 'siblingIndex', 'siblingCount', /* the method the entries call — the plan editor's shared menu reaches it through $parent */ 'action' => 'sort'])

{{-- Row-menu alternative to dragging (OP#644): sends the target sibling index, like wire:sort. --}}
@if($siblingIndex === 0)
    <flux:tooltip :content="__('budget-plan.edit.move-up-not-possible_tooltip')">
        <div><flux:menu.item disabled icon="arrow-up">{{ __('budget-plan.edit.move-up') }}</flux:menu.item></div>
    </flux:tooltip>
@else
    <flux:menu.item wire:click="{{ $action }}({{ $item->id }}, {{ $siblingIndex - 1 }})"
                    icon="arrow-up">{{ __('budget-plan.edit.move-up') }}</flux:menu.item>
@endif
@if($siblingIndex >= $siblingCount - 1)
    <flux:tooltip :content="__('budget-plan.edit.move-down-not-possible_tooltip')">
        <div><flux:menu.item disabled icon="arrow-down">{{ __('budget-plan.edit.move-down') }}</flux:menu.item></div>
    </flux:tooltip>
@else
    <flux:menu.item wire:click="{{ $action }}({{ $item->id }}, {{ $siblingIndex + 1 }})"
                    icon="arrow-down">{{ __('budget-plan.edit.move-down') }}</flux:menu.item>
@endif
