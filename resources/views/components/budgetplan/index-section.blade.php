@php use App\Models\BudgetPlan; use Illuminate\Support\Collection; @endphp
@props([
    /** Section key the open/closed choice is remembered under (see planListSection in plan-list). */
    'section',
    'defaultOpen',
    'label',
    /** @var Collection<int, BudgetPlan> original plans, amendments eager-loaded */
    'plans',
    'editHref' => null,
])

{{-- One collapsible section of the plan index (OP#585). It is rendered in its default state;
     Alpine then applies a remembered choice. A default-closed body is x-cloak'ed so it never
     flashes open. Cards have a fixed column width and flow top to bottom through CSS columns, so
     short cards stack below each other instead of leaving a gap next to a tall one. --}}
<section x-data="planListSection(@js($section), @js($defaultOpen))" {{ $attributes }}>
    <div class="flex items-center gap-1">
        <flux:button
            variant="ghost"
            size="sm"
            x-on:click="toggle"
            x-bind:aria-expanded="expanded"
            :aria-expanded="$defaultOpen ? 'true' : 'false'"
            class="group -ms-2 text-base! font-semibold"
        >
            <flux:icon.chevron-right variant="micro" class="transition-transform group-aria-expanded:rotate-90"/>
            {{ $label }}
        </flux:button>
        @if($editHref)
            <flux:button variant="subtle" size="xs" icon="pencil" :href="$editHref" :aria-label="__('budget-plan.index.edit-fiscal-year')"/>
        @endif
    </div>

    <div x-show="open" @unless($defaultOpen) x-cloak @endunless>
        @if($plans->isEmpty())
            <flux:text class="mt-2 ms-7 italic">{{ __('budget-plan.index.no-plans') }}</flux:text>
        @else
            <ul role="list" class="mt-3 ms-7 columns-2xs gap-4">
                @foreach($plans as $plan)
                    <li wire:key="plan-{{ $plan->id }}" class="mb-4 break-inside-avoid overflow-hidden rounded-xl border border-zinc-200 bg-white">
                        <div class="flex items-center justify-between gap-4 px-5 py-3.5 text-sm font-medium">
                            <flux:link :href="route('budget-plan.view', $plan->id)">{{ $plan->label() }}</flux:link>
                            <flux:badge :color="$plan->state?->color() ?? 'green'" size="sm">{{ $plan->state?->label() }}</flux:badge>
                        </div>
                        @if($plan->amendments->isNotEmpty())
                            <div class="border-t border-zinc-100 px-5 pt-2 pb-2.5">
                                <flux:text size="sm">{{ __('budget-plan.index.amendments') }}</flux:text>
                                <ul role="list">
                                    @foreach($plan->amendments as $amendment)
                                        <x-budgetplan.amendment-index-row :amendment="$amendment" wire:key="amendment-{{ $amendment->id }}"/>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
