@php use App\Models\Enums\BudgetType; use App\Models\Enums\UtilizationLevel; use Cknow\Money\Money; @endphp
@props([
    'heading',
    /* @var array{planned: Money, booked: Money, committed: Money} one side's BudgetPlanMeasures::totals() */
    'totals',
    'type' => BudgetType::EXPENSE,
])

{{-- One budget side of the plan summary (OP#640): the bar of the titel detail view's
     consumption-meter in small — indigo Gebucht, amber what is beschlossen on top — with the
     figures below and Plan as their total row. --}}
@php
    /** @var BudgetType $type */
    [$planned, $booked, $committed] = [$totals['planned'], $totals['booked'], $totals['committed']];

    // integer cents, like the consumption meter. Booked ⊆ committed, so the utilisation is
    // committed; max() only guards data breaking that invariant.
    $p = (int) $planned->getAmount();
    $b = (int) $booked->getAmount();
    $c = (int) $committed->getAmount();
    $used = max($b, $c);

    // the track runs to the larger of Plan and the utilisation, so an overrun fills it instead of
    // spilling out; a negative Gebucht (refunds outweighing bookings) simply draws no indigo
    $span = max($p, $used, 1);
    $bookedWidth = max(0, $b) / $span * 100;
    $committedWidth = max(0, $c - max(0, $b)) / $span * 100;

    $percent = UtilizationLevel::percent(Money::EUR($used), $planned);
    $level = UtilizationLevel::of(Money::EUR($used), $planned, $type);

    // what is left of the plan, or how far past it the side has run: for expenses Verfügbar /
    // Überzogen as in the meter, for income Noch offen / Mehreinnahmen — income beyond its plan
    // is more money than expected, not an overrun
    $past = $used > $p;
    $restLabel = match (true) {
        $type === BudgetType::INCOME && $past => __('budget-plan.view.summary.income-surplus'),
        $type === BudgetType::INCOME => __('budget-plan.view.summary.income-open'),
        $past => __('budget-plan.item.meter.overspent'),
        default => __('budget-plan.item.meter.available'),
    };
    $rest = Money::EUR(abs($p - $used));
@endphp

<flux:card class="space-y-5" data-summary="{{ $type->slug() }}">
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

    <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2 text-sm tabular-nums">
        <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
            <span class="size-2.5 rounded-full bg-indigo-500 dark:bg-indigo-400"></span>{{ __('budget-plan.view.col.booked') }}
        </dt>
        <dd class="text-right font-medium text-zinc-900 dark:text-zinc-100">
            <x-budgetplan.utilization-figure :amount="$booked" :planned="$planned" :type="$type"/>
        </dd>
        <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
            <span class="size-2.5 rounded-full bg-amber-400 dark:bg-amber-500"></span>{{ __('budget-plan.view.col.committed') }}
        </dt>
        <dd class="text-right font-medium text-zinc-900 dark:text-zinc-100">
            <x-budgetplan.utilization-figure :amount="$committed" :planned="$planned" :type="$type"/>
        </dd>
        <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
            <span class="size-2.5 rounded-full border border-zinc-300 bg-zinc-100 dark:border-zinc-600 dark:bg-zinc-800"></span>{{ $restLabel }}
        </dt>
        <dd @class([
            'text-right font-medium',
            'text-amber-600 dark:text-amber-400' => $level === UtilizationLevel::Warning,
            'text-red-600 dark:text-red-400' => $level === UtilizationLevel::Critical,
            'text-zinc-900 dark:text-zinc-100' => $level === UtilizationLevel::Normal,
        ])>{{ $rest->format() }}</dd>
        {{-- one row spanning both columns, so the divider runs through the column gap --}}
        <div class="col-span-2 grid grid-cols-subgrid border-t border-zinc-100 pt-2.5 font-semibold text-zinc-900 dark:border-zinc-700/60 dark:text-zinc-100">
            <dt>{{ __('budget-plan.view.col.planned') }}</dt>
            <dd class="text-right">{{ $planned->format() }}</dd>
        </div>
    </dl>
</flux:card>
