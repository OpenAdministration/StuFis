<?php

namespace App\Support\Money;

use Cknow\Money\Money;
use Livewire\Mechanisms\HandleComponents\Synthesizers\Synth;

/**
 *  Synthesizes a Money object for Livewire usage
 *  Default serialization: {"amount":"15205","currency":"EUR","formatted":"152,05&nbsp;\u20ac"}
 */
class MoneySynth extends Synth
{
    public static $key = 'money';

    #[\Override]
    public static function match($target): bool
    {
        return $target instanceof Money || $target instanceof \Money\Money;
    }

    /**
     * @return array<int, string|mixed[]>
     */
    public function dehydrate(Money $target): array
    {
        return [$target->format(), []];
    }

    public function hydrate(string $value): Money
    {
        return Money::fromMoney((new DefaultMoneyFormater)->inverse($value));
    }
}
