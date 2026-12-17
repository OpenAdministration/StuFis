@php use App\Models\BudgetPlan; @endphp
@props([
    /** @var BudgetPlan */
    'amendment',
])

{{-- One amendment inside its plan's card on the plan index. No type badge: label() already
     reads "Nachtrag vom …" for an unnamed amendment, and the card's "Nachträge" caption says
     what the list is. --}}
<li {{ $attributes->class('flex items-center justify-between gap-4 py-1.5 text-sm') }}>
    <flux:link :href="route('budget-plan.view', $amendment->id)">{{ $amendment->label() }}</flux:link>
    <flux:badge :color="$amendment->state?->color() ?? 'green'" size="sm">{{ $amendment->state?->label() }}</flux:badge>
</li>
