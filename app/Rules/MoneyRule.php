<?php

namespace App\Rules;

use Cknow\Money\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A money amount as typed into a form ("1.234,56 €", "-50", "1500,5") or an already parsed Money,
 * within $min..$max. Without bounds the range is what a decimal(12, 2) money column holds, so a
 * value that passes can always be stored.
 */
class MoneyRule implements ValidationRule
{
    /** Largest amount (in cents) a decimal(12, 2) column holds: 9.999.999.999,99 €. */
    public const int COLUMN_MAX_CENTS = 999_999_999_999;

    public function __construct(
        private readonly ?Money $min = null,
        private readonly ?Money $max = null,
    ) {}

    /**
     * Parse a German-formatted amount strictly: optional sign (also the real minus "−"), thousands
     * dots only in groups of three, at most two decimals after the comma, an optional "€". Null for
     * anything else — unlike DefaultMoneyFormater::inverse(), which turns garbage into 0.
     */
    public static function parse(string $input): ?Money
    {
        $normalized = str_replace(['€', '−', ' ', "\u{00A0}", "\u{202F}"], ['', '-', '', '', ''], trim($input));

        if (preg_match('/^([+-]?)(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/', $normalized, $match) !== 1) {
            return null;
        }

        $cents = ltrim(str_replace('.', '', $match[2]).str_pad($match[3] ?? '', 2, '0'), '0') ?: '0';

        return Money::EUR(($match[1] === '-' && $cents !== '0' ? '-' : '').$cents);
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $money = $value instanceof Money ? $value : (is_string($value) ? self::parse($value) : null);

        if (! $money instanceof Money) {
            $fail(__('errors.money.format'));

            return;
        }

        $min = $this->min ?? Money::EUR(-self::COLUMN_MAX_CENTS);
        $max = $this->max ?? Money::EUR(self::COLUMN_MAX_CENTS);

        if ($money->lessThan($min)) {
            $fail(__('errors.money.min', ['min' => $min->format()]));
        } elseif ($money->greaterThan($max)) {
            $fail(__('errors.money.max', ['max' => $max->format()]));
        }
    }
}
