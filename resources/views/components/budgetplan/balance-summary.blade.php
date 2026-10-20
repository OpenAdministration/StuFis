@php use Cknow\Money\Money; @endphp
@props([
    /* @var array{planned: Money, booked: Money, committed: Money} income side's BudgetPlanMeasures::totals() */
    'income',
    /* @var array{planned: Money, booked: Money, committed: Money} expense side's BudgetPlanMeasures::totals() */
    'expense',
])

{{-- Gebucht and Beschlossen each swing out from a zero line: right for a surplus, left for a shortfall --}}
@php
    $balances = [
        'booked' => $income['booked']->subtract($expense['booked']),
        'committed' => $income['committed']->subtract($expense['committed']),
    ];
    // signed, so the figure doesn't rely on colour alone
    $figure = fn (Money $balance): array => [
        'text' => ($balance->isPositive() ? '+' : '').$balance->format(),
        'color' => $balance->isNegative() ? 'text-red-600 dark:text-red-400' : 'text-green-700 dark:text-green-400',
    ];
    $planned = $figure($income['planned']->subtract($expense['planned']));

    // the larger swing fills its half; the scale floor (a tenth of the bigger plan side) keeps a
    // Saldo of a few euros from looking like a full one
    $floor = intdiv(max((int) $income['planned']->getAmount(), (int) $expense['planned']->getAmount()), 10);
    $scale = max(abs((int) $balances['booked']->getAmount()), abs((int) $balances['committed']->getAmount()), $floor, 1);

    $rows = collect($balances)->map(fn (Money $balance, string $measure): array => [
        'label' => __("budget-plan.view.col.$measure"),
        'balance' => $balance,
        ...$figure($balance),
        'width' => abs((int) $balance->getAmount()) / $scale * 50,
    ]);
@endphp

{{-- flex column: the Plan row sinks to the bottom, level with the side cards' --}}
<flux:card class="flex flex-col gap-5" data-summary="balance">
    <div class="flex items-center justify-between gap-4">
        <flux:heading>{{ __('budget-plan.view.summary.balance') }}</flux:heading>
        <flux:tooltip toggleable>
            <flux:button icon="information-circle" size="xs" variant="subtle"
                         :aria-label="__('budget-plan.view.summary.balance-hint-label')"/>
            <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                {{ __('budget-plan.view.summary.balance-hint') }}
            </flux:tooltip.content>
        </flux:tooltip>
    </div>

    <div class="flex flex-1 flex-col gap-3.5 text-sm tabular-nums">
        @foreach($rows as $row)
            <div class="space-y-1.5">
                <div class="flex justify-between gap-4">
                    <span class="text-zinc-500 dark:text-zinc-400">{{ $row['label'] }}</span>
                    <span class="font-medium {{ $row['color'] }}">{{ $row['text'] }}</span>
                </div>
                <div class="relative h-2 rounded bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                    @if($row['width'] > 0)
                        <div @class([
                            'absolute inset-y-0',
                            'left-1/2 rounded-r bg-green-600 dark:bg-green-500' => $row['balance']->isPositive(),
                            'right-1/2 rounded-l bg-red-600 dark:bg-red-500' => $row['balance']->isNegative(),
                        ]) style="width: {{ $row['width'] }}%"></div>
                    @endif
                    <div class="absolute -inset-y-0.75 left-1/2 w-0.5 -translate-x-1/2 bg-zinc-900 dark:bg-zinc-100"></div>
                </div>
            </div>
        @endforeach

        <div class="mt-auto flex justify-between gap-4 border-t border-zinc-100 pt-2.5 font-semibold dark:border-zinc-700/60">
            <span class="text-zinc-900 dark:text-zinc-100">{{ __('budget-plan.view.col.planned') }}</span>
            <span class="{{ $planned['color'] }}">{{ $planned['text'] }}</span>
        </div>
    </div>
</flux:card>
