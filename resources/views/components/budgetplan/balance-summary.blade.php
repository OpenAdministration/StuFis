@php use App\Support\Money\SignedMoney; use Cknow\Money\Money; @endphp
@props([
    /* @var array{planned: Money, booked: Money, committed: Money} income side's BudgetPlanMeasures::totals() */
    'income',
    /* @var array{planned: Money, booked: Money, committed: Money} expense side's BudgetPlanMeasures::totals() */
    'expense',
    /* @var \App\Support\Budget\OpeningBalance|null the plan's Anfangsbestand (OP#652/OP#653); null for an amendment */
    'opening' => null,
])

{{--
    OP#653, row for row like the side cards:
      Anfangsbestand      in the strip where they have their meter — the actual one once known
                          (Konten/Kassen at the fiscal year's start), else the estimate (≈)
      Gebucht             Einnahmen − Ausgaben, booked
      Beschlossen         Einnahmen − Ausgaben, committed
      Aktuelles Ergebnis  Anfangsbestand + Gebucht — ≈ while it rests on the estimate
      Geplantes Ergebnis  estimated Anfangsbestand + Einnahmen − Ausgaben, planned
--}}
@php
    $estimated = $opening?->estimated();
    $actual = $opening?->usesActual() ? $opening->actual() : null;
    $openingInEffect = $opening?->effective();
    $openingEstimated = $actual === null && $estimated !== null;

    // a plan without any Anfangsbestand: whoever may set it gets the way there
    $optionsUrl = $opening !== null && $openingInEffect === null && auth()->user()?->can('update-options', $opening->plan())
        ? route('budget-plan.edit', ['plan_id' => $opening->plan()->id, 'tab' => 'balance'])
        : null;

    $differences = collect(['booked', 'committed'])->mapWithKeys(fn (string $measure): array => [
        $measure => $income[$measure]->subtract($expense[$measure]),
    ]);
    $current = ($openingInEffect ?? Money::EUR(0))->add($differences['booked']);
    $planned = ($estimated ?? Money::EUR(0))->add($income['planned'])->subtract($expense['planned']);
    // signed, so the figure doesn't rely on colour alone
    $color = fn (Money $balance): string => $balance->isNegative() ? 'text-red-600 dark:text-red-400' : 'text-green-700 dark:text-green-400';
@endphp

{{-- flex column: the planned result sinks to the bottom, level with the side cards' Plan --}}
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

    {{-- the side cards' meter strip: same height, so the rows below line up with theirs; the
         Anfangsbestand sits in it, overflowing the strip evenly into the gaps around it --}}
    <div class="flex h-3 items-center justify-between gap-4 text-sm tabular-nums" @if($opening !== null) data-opening-row @endif>
        @if($opening !== null)
            <span class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
                <x-budgetplan.estimate-mark :hint="$openingEstimated ? __('budget-plan.view.summary.opening-estimate-hint') : null"/>
                {{ __('budget-plan.view.summary.opening') }}
            </span>
            <span class="flex items-center justify-end gap-1 font-medium text-zinc-900 dark:text-zinc-100">
                @if($actual !== null)
                    <flux:tooltip toggleable>
                        <flux:button icon="information-circle" size="xs" variant="subtle" class="-my-1"
                                     :aria-label="__('budget-plan.view.summary.opening-breakdown-label')"/>
                        <flux:tooltip.content class="min-w-[16rem] space-y-1 tabular-nums">
                            <div class="font-medium">{{ __('budget-plan.view.summary.opening-breakdown-at', ['date' => $opening->date()->format('d.m.Y')]) }}</div>
                            @foreach($opening->breakdown() as $row)
                                <div class="flex justify-between gap-4">
                                    <span>{{ $row['account']->name }}</span>
                                    <span>{{ $row['balance']?->format() ?? '–' }}</span>
                                </div>
                            @endforeach
                            @if($estimated !== null)
                                <div class="flex justify-between gap-4 opacity-75">
                                    <span>{{ __('budget-plan.view.summary.opening-estimate-was') }}</span>
                                    <span>{{ $estimated->format() }}</span>
                                </div>
                            @endif
                        </flux:tooltip.content>
                    </flux:tooltip>
                    {{ $actual->format() }}
                @elseif($estimated !== null)
                    {{ $estimated->format() }}
                @elseif($optionsUrl !== null)
                    <flux:link :href="$optionsUrl" wire:navigate class="inline-flex items-center gap-1 font-normal" data-opening-set>
                        <flux:icon.cog-6-tooth variant="micro"/>{{ __('budget-plan.view.summary.opening-not-set') }}
                    </flux:link>
                @else
                    <span class="font-normal text-zinc-500 dark:text-zinc-400">{{ __('budget-plan.view.summary.opening-not-set') }}</span>
                @endif
            </span>
        @endif
    </div>

    {{-- every dt/dd pair sits in a div: a <dl> may not mix wrapped and bare pairs. Three rows, then
         the planned result in a last row that takes the spare height and sits at its bottom — the
         same grid as the side cards, so the divider keeps their spacing --}}
    <dl class="grid flex-1 grid-cols-[1fr_auto] grid-rows-[auto_auto_auto_1fr] gap-x-4 gap-y-2 text-sm tabular-nums">
        @foreach($differences as $measure => $balance)
            <div class="contents" data-result="{{ $measure }}">
                <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
                    <x-budgetplan.measure-dot :measure="$measure"/>
                    {{ __("budget-plan.view.col.$measure") }}
                </dt>
                <dd class="text-right font-medium {{ $color($balance) }}">{{ SignedMoney::format($balance) }}</dd>
            </div>
        @endforeach

        <div class="contents" data-result="current">
            <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
                <x-budgetplan.estimate-mark/>
                {{ __('budget-plan.view.summary.current-result') }}
            </dt>
            {{-- an estimated Anfangsbestand makes the result an estimate too: ≈ in front of the amount --}}
            <dd class="flex items-center justify-end gap-1 text-right font-medium {{ $color($current) }}">
                @if($openingEstimated)
                    <x-budgetplan.estimate-mark :hint="__('budget-plan.view.summary.result-estimate-hint')"/>
                @endif
                {{ SignedMoney::format($current) }}
            </dd>
        </div>

        <div class="col-span-2 grid grid-cols-subgrid self-end border-t border-zinc-100 pt-2.5 font-semibold dark:border-zinc-700/60" data-result="planned">
            <dt class="text-zinc-900 dark:text-zinc-100">{{ __('budget-plan.view.summary.planned-result') }}</dt>
            <dd class="text-right {{ $color($planned) }}">{{ SignedMoney::format($planned) }}</dd>
        </div>
    </dl>
</flux:card>
