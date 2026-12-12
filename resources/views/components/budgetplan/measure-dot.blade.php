@props([
    /* booked | committed | rest — the colours of the consumption meter */
    'measure',
])
{{-- legend dot in front of a summary figure, matching the meter bar's segment of the same measure --}}
<span {{ $attributes->class([
    'size-2.5 shrink-0 rounded-full',
    match ($measure) {
        'booked' => 'bg-indigo-500 dark:bg-indigo-400',
        'committed' => 'bg-amber-400 dark:bg-amber-500',
        default => 'border border-zinc-300 bg-zinc-100 dark:border-zinc-600 dark:bg-zinc-800',
    },
]) }} aria-hidden="true"></span>
