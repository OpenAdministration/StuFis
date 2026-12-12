@php use App\Models\Enums\BudgetType; use App\Models\Enums\UtilizationLevel; use Cknow\Money\Money; @endphp
@props([
    'heading',
    /* @var array{planned: Money, booked: Money, committed: Money} one side's BudgetPlanMeasures::totals() */
    'totals',
    'type' => BudgetType::EXPENSE,
])

{{-- the titel detail view's consumption meter in small, with the figures below and Plan as their total --}}
@php
    /** @var BudgetType $type */
    [$planned, $booked, $committed] = [$totals['planned'], $totals['booked'], $totals['committed']];

    // booked ⊆ committed, so the utilisation is committed; max() only guards broken data
    $p = (int) $planned->getAmount();
    $b = (int) $booked->getAmount();
    $c = (int) $committed->getAmount();
    $used = max($b, $c);

    // the track runs to the larger of Plan and the utilisation, so an overrun fills it
    $span = max($p, $used, 1);
    $bookedWidth = max(0, $b) / $span * 100;
    $committedWidth = max(0, $c - max(0, $b)) / $span * 100;

    $percent = UtilizationLevel::percent(Money::EUR($used), $planned);
    $level = UtilizationLevel::of(Money::EUR($used), $planned, $type);

    // income past its plan is more money than expected, not an overrun
    $past = $used > $p;
    $restLabel = match (true) {
        $type === BudgetType::INCOME && $past => __('budget-plan.view.summary.income-surplus'),
        $type === BudgetType::INCOME => __('budget-plan.view.summary.income-open'),
        $past => __('budget-plan.item.meter.overspent'),
        default => __('budget-plan.item.meter.available'),
    };
    $rest = Money::EUR(abs($p - $used));

    $figures = [
        ['label' => __('budget-plan.view.col.booked'), 'amount' => $booked, 'measure' => 'booked'],
        ['label' => __('budget-plan.view.col.committed'), 'amount' => $committed, 'measure' => 'committed'],
    ];
@endphp

{{-- flex column: the Plan row sinks to the bottom, level with the other cards' --}}
<flux:card class="flex flex-col gap-5" data-summary="{{ $type->slug() }}">
    <div class="flex items-center justify-between gap-4">
        <flux:heading>{{ $heading }}</flux:heading>
        @if($percent !== null)
            <flux:badge :color="$level->color()" :icon="$level->icon()" size="sm">
                {{ __('budget-plan.utilization.of-plan', ['percent' => $percent]) }}
            </flux:badge>
        @endif
    </div>

    <div class="flex h-3 w-full overflow-hidden rounded-md bg-zinc-100 ring-1 ring-black/5 dark:bg-zinc-800 dark:ring-white/10" aria-hidden="true">
        @if($bookedWidth > 0)
            <div class="h-full bg-indigo-500 dark:bg-indigo-400" style="width: {{ $bookedWidth }}%"></div>
        @endif
        @if($committedWidth > 0)
            <div class="h-full bg-amber-400 dark:bg-amber-500" style="width: {{ $committedWidth }}%"></div>
        @endif
    </div>

    {{-- every dt/dd pair sits in a div: a <dl> may not mix wrapped and bare pairs --}}
    {{-- three figure rows, then Plan in a last row that takes the spare height and sits at its bottom --}}
    <dl class="grid flex-1 grid-cols-[1fr_auto] grid-rows-[auto_auto_auto_1fr] gap-x-4 gap-y-2 text-sm tabular-nums">
        @foreach($figures as $figure)
            <div class="contents">
                <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
                    <x-budgetplan.measure-dot :measure="$figure['measure']"/>{{ $figure['label'] }}
                </dt>
                <dd class="text-right font-medium text-zinc-900 dark:text-zinc-100">
                    <x-budgetplan.utilization-figure :amount="$figure['amount']" :planned="$planned" :type="$type"/>
                </dd>
            </div>
        @endforeach
        <div class="contents">
            <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
                <x-budgetplan.measure-dot measure="rest"/>{{ $restLabel }}
            </dt>
            <dd @class([
                'text-right font-medium',
                'text-amber-600 dark:text-amber-400' => $level === UtilizationLevel::Warning,
                'text-red-600 dark:text-red-400' => $level === UtilizationLevel::Critical,
                'text-zinc-900 dark:text-zinc-100' => $level === UtilizationLevel::Normal,
            ])>{{ $rest->format() }}</dd>
        </div>
        {{-- spans both columns so the divider runs through the column gap --}}
        <div class="col-span-2 grid grid-cols-subgrid self-end border-t border-zinc-100 pt-2.5 font-semibold text-zinc-900 dark:border-zinc-700/60 dark:text-zinc-100">
            <dt>{{ __('budget-plan.view.col.planned') }}</dt>
            <dd class="text-right">{{ $planned->format() }}</dd>
        </div>
    </dl>
</flux:card>
