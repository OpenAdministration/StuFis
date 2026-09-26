@php use App\Models\BudgetItem; use App\Models\Enums\UtilizationLevel; use Cknow\Money\Money; @endphp
@props([
    // BudgetItem — the titel, annotated by BudgetPlanMeasures (forItem() / annotate()) with the
    // view-only Money figures: planned (the Soll / budgeted ceiling), booked (Gebucht) and
    // committed (Beschlossen; booked ⊆ committed, guaranteed while every booking has a parent project)
    'item',
])

@php
    /** @var BudgetItem $item */
    if (! $item->planned instanceof Money || ! $item->booked instanceof Money || ! $item->committed instanceof Money) {
        throw new LogicException("Titel {$item->id} reached the consumption meter without its figures — run it through BudgetPlanMeasures first.");
    }

    [$planned, $booked, $committed, $type] = [$item->planned, $item->booked, $item->committed, $item->budget_type];

    // Work in integer minor units (cents) so the segment maths is exact and never drifts from
    // the formatted figures. Booked ⊆ committed (see prop note), so the utilisation is committed;
    // max() only guards data breaking that invariant (a booking without a project), which would
    // otherwise read as "0 % vom Plan" beside a non-zero Gebucht.
    $p = (int) $planned->getAmount();
    $b = (int) $booked->getAmount();
    $c = (int) $committed->getAmount();
    $used = max($b, $c);

    // The track runs from 0 — or from a negative Gebucht, when refunds outweigh the bookings — to
    // the larger of Plan or the utilisation, so an overspend (up to 400 %+) stays on-screen with the
    // 100 % Soll line drawn proportionally inside it (matches the PM draft).
    $trackMin = min(0, $b);
    $trackMax = max($p, $used);
    $span = max($trackMax - $trackMin, 1); // guard: an unbudgeted (Plan = 0) titel would divide by zero

    $pos = static fn (int $cents): float => ($cents - $trackMin) / $span * 100;       // a point on the track, in %
    $width = static fn (int $from, int $to): float => max(0, $to - $from) / $span * 100; // a stretch of it, in %

    // Ordered segments, left to right: indigo = Gebucht (real, settled money) — spanning 0 → Gebucht,
    // or Gebucht → 0 left of the 0 line when refunds outweigh the bookings — then amber =
    // zusätzlich Beschlossen (reserved, pending). An overrun is not coloured separately — the Soll
    // line marks where the plan ends, and the badge/figures below carry the threshold grading.
    $segments = [
        ['w' => $width(min(0, $b), max(0, $b)), 'class' => 'bg-indigo-500 dark:bg-indigo-400'],
        ['w' => $width(max(0, $b), max(0, $c)), 'class' => 'bg-amber-400 dark:bg-amber-500'],
    ];

    $available = max(0, $p - $used);           // remainder shown while under budget
    $overrun = max(0, $used - $p);             // amount past the Soll shown once overspent
    $sollPct = $pos($p);                       // position of the 100 % (Soll) marker
    $ratioPct = UtilizationLevel::percent(Money::EUR($used), $planned); // utilisation as % of Soll, for the badge
    $overspent = $used > $p;
    // the badge and figures are graded by the configurable thresholds (same as the plan tree),
    // while the Soll marker and the Verfügbar/Überzogen flip stay factual about crossing 100 %
    $level = UtilizationLevel::of(Money::EUR($used), $planned, $type);

    // Marker lines, each drawn only once the bar runs past it — a line flush with the bar's end
    // would say nothing: the Soll (100 %) once overspent, the critical threshold once past it,
    // and 0 once a negative Gebucht extends the bar to its left.
    $criticalPercent = UtilizationLevel::thresholds()[1];
    $criticalPct = $pos(intdiv($p * $criticalPercent, 100));
    $zeroPct = $pos(0);
    $showZero = $trackMin < 0;
    $showSoll = $p > 0 && $overspent;
    $showCritical = $p > 0 && $level === UtilizationLevel::Critical;

    // Captions hang below the bar. Keep each inside the card: it sits left of its line once the
    // line is past halfway. With both lines shown, the Soll caption sits left of its line whenever
    // there's room (> 15 %), turning away from the critical one; if the lines are still too close
    // for two captions side by side, the critical caption drops to a second row. "Too close" is a
    // share of the bar's width, so it depends on the screen: a caption is ~100 px, which is ~35 %
    // of a phone-width bar but under 20 % from the sm breakpoint up.
    $gap = $criticalPct - $sollPct;
    $stackOnPhone = $showSoll && $showCritical && $gap < 35;
    $stackFromSm = $showSoll && $showCritical && $gap < 20;

    $markers = array_filter([
        $showZero ? [
            'key' => 'zero', 'pct' => $zeroPct, 'label' => __('budget-plan.item.meter.zero'),
            'left' => $zeroPct > 50, 'stackable' => false,
        ] : null,
        $showSoll ? [
            'key' => 'soll', 'pct' => $sollPct, 'label' => __('budget-plan.item.meter.soll'),
            'left' => $showCritical ? $sollPct > 15 : $sollPct > 50, 'stackable' => false,
        ] : null,
        $showCritical ? [
            'key' => 'critical', 'pct' => $criticalPct, 'label' => __('budget-plan.item.meter.critical', ['percent' => $criticalPercent]),
            'left' => $criticalPct > 50, 'stackable' => true,
        ] : null,
    ]);
@endphp

<flux:card class="space-y-5">
    <div class="flex items-center justify-between gap-4">
        <flux:heading size="lg">{{ __('budget-plan.item.meter.heading') }}</flux:heading>
        @if($ratioPct !== null)
            <flux:badge :color="$level->color()" :icon="$level->icon()" size="sm">
                {{ $ratioPct }} % {{ __('budget-plan.item.meter.of-soll') }}
            </flux:badge>
        @endif
    </div>

    {{-- the bar --}}
    {{-- margin (not padding: the markers span this box's height) leaves room for the captions
         below the bar, before the legend's divider — one more row when they are stacked --}}
    <div @class([
        'relative',
        'mb-9' => $markers !== [] && ! $stackOnPhone,
        'mb-14' => $stackOnPhone,
        'sm:mb-9' => $stackOnPhone && ! $stackFromSm,
    ])>
        <div class="flex h-7 w-full overflow-hidden rounded-lg bg-zinc-100 ring-1 ring-black/5 dark:bg-zinc-800 dark:ring-white/10">
            @foreach($segments as $segment)
                @if($segment['w'] > 0)
                    <div class="{{ $segment['class'] }} h-full" style="width: {{ $segment['w'] }}%"></div>
                @endif
            @endforeach
        </div>

        {{-- zinc-900 in both themes: a marker only ever sits on a filled segment, and it is the one
             tone contrasting with indigo and amber alike (≥ 4:1 light, ≥ 5.9:1 dark) — lighter
             greys all but vanish on amber --}}
        @foreach($markers as $marker)
            <div class="absolute inset-y-0 w-0.5 -translate-x-1/2 bg-zinc-900" style="left: {{ $marker['pct'] }}%" data-marker="{{ $marker['key'] }}">
                <span @class([
                    'absolute top-full text-xs font-medium whitespace-nowrap text-zinc-500 dark:text-zinc-400',
                    'mt-1.5' => ! ($marker['stackable'] && $stackOnPhone),
                    'mt-6.5' => $marker['stackable'] && $stackOnPhone,
                    'sm:mt-1.5' => $marker['stackable'] && $stackOnPhone && ! $stackFromSm,
                    'end-0 text-right' => $marker['left'],
                    'start-0' => ! $marker['left'],
                ])>{{ $marker['label'] }}</span>
            </div>
        @endforeach
    </div>

    {{-- legend / figures --}}
    <div class="flex flex-wrap items-center gap-x-8 gap-y-3 border-t border-zinc-100 pt-4 text-sm dark:border-zinc-700/60">
        <span class="flex items-center gap-2">
            <span class="size-2.5 rounded-full bg-indigo-500 dark:bg-indigo-400"></span>
            <span class="text-zinc-500 dark:text-zinc-400">{{ __('budget-plan.view.col.booked') }}</span>
            {{-- colour sits on the wrapper so a flagged figure's own colour overrides it --}}
            <span class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100"><x-budgetplan.utilization-figure :amount="$booked" :planned="$planned" :type="$type"/></span>
        </span>
        <span class="flex items-center gap-2">
            <span class="size-2.5 rounded-full bg-amber-400 dark:bg-amber-500"></span>
            <span class="text-zinc-500 dark:text-zinc-400">{{ __('budget-plan.view.col.committed') }}</span>
            <span class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100"><x-budgetplan.utilization-figure :amount="$committed" :planned="$planned" :type="$type"/></span>
        </span>
        {{-- while under budget this shows what's left (Verfügbar); once over, it flips to the
             amount past the Soll (Überzogen) — showing "Verfügbar 0" when overspent would mislead --}}
        <span class="flex items-center gap-2">
            <span class="size-2.5 rounded-full border border-zinc-300 bg-zinc-100 dark:border-zinc-600 dark:bg-zinc-800"></span>
            <span class="text-zinc-500 dark:text-zinc-400">{{ $overspent ? __('budget-plan.item.meter.overspent') : __('budget-plan.item.meter.available') }}</span>
            <span @class([
                'font-medium tabular-nums',
                'text-amber-600 dark:text-amber-400' => $level === UtilizationLevel::Warning,
                'text-red-600 dark:text-red-400' => $level === UtilizationLevel::Critical,
                'text-zinc-900 dark:text-zinc-100' => $level === UtilizationLevel::Normal,
            ])>{{ ($overspent ? Money::EUR($overrun) : Money::EUR($available))->format() }}</span>
        </span>
        <span class="flex items-center gap-2 ms-auto">
            <span class="text-zinc-500 dark:text-zinc-400">{{ __('budget-plan.view.col.planned') }}</span>
            <span class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">{{ $planned->format() }}</span>
        </span>
    </div>
</flux:card>
