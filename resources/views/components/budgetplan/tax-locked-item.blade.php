@props(['label'])

{{-- A row-menu entry that a tax budget, or a group holding one, cannot use (OP#673): a converted or
     copied tax budget would lose its tax link. Disabled with the reason, not hidden. --}}
<flux:tooltip :content="__('budget-plan.edit.tax-locked')">
    <div><flux:menu.item disabled>{{ $label }}</flux:menu.item></div>
</flux:tooltip>
