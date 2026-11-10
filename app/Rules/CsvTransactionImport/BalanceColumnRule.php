<?php

namespace App\Rules\CsvTransactionImport;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Translation\PotentiallyTranslatedString;

class BalanceColumnRule implements ValidationRule
{
    private readonly Collection $differences;

    private readonly Collection $balances;

    private readonly ?string $initalBalance;

    public function __construct(Collection $differences, Collection $balances, ?string $initalBalance)
    {
        // make sure all given Money strings have the same format: XXXX.XX (2 decimals, with . as separator)
        $this->differences = $differences->map(fn ($item): string => number_format((float) str_replace(',', '.', $item ?? ''), 2, '.', ''));
        $this->balances = $balances->map(fn ($item): string => number_format((float) str_replace(',', '.', $item ?? ''), 2, '.', ''));
        $this->initalBalance = is_null($initalBalance) ? null : number_format((float) str_replace(',', '.', $initalBalance), 2, '.', '');
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string): PotentiallyTranslatedString  $fail
     */
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            // if there is no initial balance (no prior transaction) then make sure the first csv entry as correct
            $currentBalance = $this->initalBalance ?? bcsub((string) $this->balances[0], (string) $this->differences[0], 2);
            foreach ($this->differences as $id => $currentValue) {
                $currentBalance = bcadd($currentBalance, (string) $currentValue, 2);
                $csvBalance = $this->balances->get($id);
                if ($currentBalance !== $csvBalance) {
                    $fail(__('konto.csv-verify-balance-error', [
                        'error-in-row' => $id + 1,
                        'calc-saldo' => $currentBalance,
                        'csv-saldo' => $csvBalance,
                    ]));
                }
            }
        } catch (\ValueError) {
            // thrown by bcsub and bc add
            $fail(__('konto.csv-verify-balance-error-wrong-datatype'));
        }
    }
}
