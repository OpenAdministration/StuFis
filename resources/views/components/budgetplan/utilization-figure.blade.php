@php use App\Models\Enums\BudgetType; use App\Models\Enums\UtilizationLevel; use Cknow\Money\Money; @endphp
@props([
    'amount',   // Money — the figure shown (Gebucht or Beschlossen)
    'planned',  // Money — the Plan it is graded against
    'type' => BudgetType::EXPENSE,
])

@php
    /** @var Money $amount */
    /** @var Money $planned */
    $level = UtilizationLevel::of($amount, $planned, $type);
    $percent = UtilizationLevel::percent($amount, $planned);

    // the percentage is spelled out as screen-reader text and repeated in the tooltip, so the
    // hover is only a convenience — colour and icon shape carry the level on their own
    $detail = $level === UtilizationLevel::Normal ? null : $level->label().' · '.($percent === null
        ? __('budget-plan.utilization.unplanned')
        : __('budget-plan.utilization.of-plan', ['percent' => $percent]));
@endphp

@if($detail === null)
    <span {{ $attributes }}>{{ $amount->format() }}</span>
@else
    <span {{ $attributes->class([
        'inline-flex items-center gap-1 tabular-nums',
        'text-amber-600 dark:text-amber-400' => $level === UtilizationLevel::Warning,
        'text-red-600 dark:text-red-400' => $level === UtilizationLevel::Critical,
    ]) }} data-utilization="{{ $level->value }}">
        <flux:tooltip :content="$detail" class="flex">
            <flux:icon :icon="$level->icon()" variant="micro" aria-hidden="true"/>
        </flux:tooltip>
        {{-- self-baseline makes the figure (not the icon's bottom edge) the box's baseline, so the
             number sits on the same line as the text around it --}}
        <span class="self-baseline">{{ $amount->format() }}</span>
        <span class="sr-only">({{ $detail }})</span>
    </span>
@endif
