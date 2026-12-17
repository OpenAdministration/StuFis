@props([
    /* what is estimated here, shown on hover/focus; null renders the empty slot only */
    'hint' => null,
])
{{--
    "≈" in front of a label marks an estimated amount; the tooltip says what it rests on. It sits
    where the side cards put their coloured dots (same width, same gap), and a row without an
    estimate gets the empty slot, so the labels of all three summary cards line up.
    Focusable, so the hint also reaches keyboard users.
--}}
@if($hint !== null)
    <flux:tooltip :content="$hint">
        <span tabindex="0" data-estimate-mark
              {{ $attributes->class('-mx-0.5 inline-flex w-3.5 shrink-0 cursor-help justify-center rounded text-base leading-none font-semibold text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 focus-visible:outline-2 dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-200') }}>
            <span aria-hidden="true">≈</span>
            <span class="sr-only">{{ __('budget-plan.opening-balance.estimated') }}</span>
        </span>
    </flux:tooltip>
@else
    <span {{ $attributes->class('w-2.5 shrink-0') }} aria-hidden="true"></span>
@endif
