@php use Cknow\Money\Money; @endphp
@props([
    /* @var Money a Saldo: positive is a surplus, negative a shortfall */
    'balance',
])

{{-- A Saldo figure in the plan summary (OP#640): red when negative, green otherwise (as the old
     summary tiles), and signed with an arrow so it doesn't rely on colour alone. --}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1',
    'text-red-600 dark:text-red-400' => $balance->isNegative(),
    'text-green-700 dark:text-green-400' => ! $balance->isNegative(),
]) }}>
    @if($balance->isPositive())
        <flux:icon.arrow-up variant="micro" aria-hidden="true"/>
    @elseif($balance->isNegative())
        <flux:icon.arrow-down variant="micro" aria-hidden="true"/>
    @endif
    <span>{{ $balance->isPositive() ? '+' : '' }}{{ $balance->format() }}</span>
</span>
