<?php

use App\Rules\MoneyRule;
use App\Support\Money\SignedMoney;
use Cknow\Money\Money;
use Illuminate\Support\Facades\Validator;

/** @return list<string> the messages the rule fails $value with */
function moneyRuleErrors(mixed $value, ?MoneyRule $rule = null): array
{
    return Validator::make(['amount' => $value], ['amount' => [$rule ?? new MoneyRule]])->errors()->get('amount');
}

it('parses German-formatted amounts strictly', function (string $input, ?int $cents): void {
    expect(MoneyRule::parse($input))->toEqual($cents === null ? null : Money::EUR($cents));
})->with([
    'plain' => ['1500', 150000],
    'thousands and cents' => ['1.500,50', 150050],
    'one decimal' => ['1500,5', 150050],
    'with euro sign' => ['1.500,50 €', 150050],
    'negative' => ['-50,00', -5000],
    'real minus sign' => ['−50,00', -5000],
    'explicit plus' => ['+50', 5000],
    'negative zero' => ['-0,00', 0],
    'letters' => ['abc', null],
    'english decimal point' => ['1500.50', null],
    'three decimals' => ['1,505', null],
    'broken thousands group' => ['1.50', null],
    'empty' => ['', null],
]);

it('parses what Money::format() puts back into the field', function (): void {
    expect(MoneyRule::parse(Money::EUR(-150050)->format()))->toEqual(Money::EUR(-150050));
});

it('accepts valid amounts and Money objects', function (): void {
    expect(moneyRuleErrors('1.234,56 €'))->toBe([])
        ->and(moneyRuleErrors(Money::EUR(-100)))->toBe([]);
});

it('fails malformed input instead of storing it as 0', function (): void {
    expect(moneyRuleErrors('abc'))->toBe([__('errors.money.format')])
        ->and(moneyRuleErrors(12.5))->toBe([__('errors.money.format')]);
});

it('keeps amounts within what a decimal(12, 2) column holds by default', function (): void {
    expect(moneyRuleErrors('9.999.999.999,99'))->toBe([])
        ->and(moneyRuleErrors('10.000.000.000'))->toBe([__('errors.money.max', ['max' => Money::EUR(MoneyRule::COLUMN_MAX_CENTS)->format()])])
        ->and(moneyRuleErrors('-10.000.000.000'))->toHaveCount(1);
});

it('applies custom bounds', function (): void {
    $rule = new MoneyRule(min: Money::EUR(0), max: Money::EUR(10000));

    expect(moneyRuleErrors('-0,01', $rule))->toBe([__('errors.money.min', ['min' => Money::EUR(0)->format()])])
        ->and(moneyRuleErrors('100,01', $rule))->toBe([__('errors.money.max', ['max' => Money::EUR(10000)->format()])])
        ->and(moneyRuleErrors('100', $rule))->toBe([]);
});

it('signs amounts with a real minus sign and an explicit plus', function (): void {
    expect(SignedMoney::format(Money::EUR(-20000)))->toBe('−200,00 €')
        ->and(SignedMoney::format(Money::EUR(20000)))->toBe('+200,00 €')
        ->and(SignedMoney::format(Money::EUR(0)))->toBe('0,00 €');
});
