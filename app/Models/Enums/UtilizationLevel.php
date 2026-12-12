<?php

namespace App\Models\Enums;

use App\Models\Setting;
use Cknow\Money\Money;

/**
 * How far a budget title's figure (Gebucht or Beschlossen) has run past its Plan, graded against
 * the instance-wide thresholds `budget.utilization.warning_percent` / `.critical_percent`. Each
 * budget side is graded only while its switch (`budget.utilization.expense` / `.income`) is on.
 * Display only — no level ever blocks a booking (that would be a status rule, OP#589).
 */
enum UtilizationLevel: string
{
    case Normal = 'normal';
    case Warning = 'warning';
    case Critical = 'critical';

    /**
     * Grade $amount against $planned. A level is reached once the amount runs strictly past its
     * threshold, so a title used to exactly 100 % is not yet flagged. A side whose switch is off
     * is never graded — by default that is income, since income beyond its plan is more money than
     * expected rather than an overrun. A title without a plan (Plan = 0) that carries any amount
     * is past every threshold.
     */
    public static function of(Money $amount, Money $planned, BudgetType $type = BudgetType::EXPENSE): self
    {
        $a = (int) $amount->getAmount();
        $p = (int) $planned->getAmount();

        if ($a <= 0 || ! self::isGraded($type)) {
            return self::Normal;
        }

        [$warning, $critical] = self::thresholds();

        // integer cents × percent on both sides, so the comparison is exact
        return match (true) {
            $a * 100 > $critical * $p => self::Critical,
            $a * 100 > $warning * $p => self::Warning,
            default => self::Normal,
        };
    }

    /**
     * $amount as a whole percentage of $planned, or null for an unbudgeted (Plan = 0) title.
     *
     * Rounded up, never to nearest: thresholds are whole percents compared strictly (see of()), so
     * a ceiling keeps the shown figure in line with the level — 100.4 % reads 101 % beside its
     * warning, 149.6 % reads 150 % and stays below a 150 % critical threshold. Integer maths, as
     * a float ratio like 110 / 100 × 100 = 110.00000000000001 would ceil to 111.
     */
    public static function percent(Money $amount, Money $planned): ?int
    {
        $p = (int) $planned->getAmount();

        if ($p <= 0) {
            return null;
        }

        $scaled = (int) $amount->getAmount() * 100;

        // ceil(x / p) for positive p: intdiv truncates toward zero, i.e. already ceils a negative x
        return $scaled > 0 ? intdiv($scaled + $p - 1, $p) : intdiv($scaled, $p);
    }

    /**
     * The configured [warning, critical] thresholds in percent, read once per request — the plan
     * tree grades two figures on every row, and each Setting::get() is a query.
     *
     * @return array{int, int}
     */
    public static function thresholds(): array
    {
        return once(fn (): array => [
            (int) Setting::get('budget.utilization.warning_percent'),
            (int) Setting::get('budget.utilization.critical_percent'),
        ]);
    }

    /** Whether the settings switch the grading on for this budget side (read once per request and side). */
    public static function isGraded(BudgetType $type): bool
    {
        $key = 'budget.utilization.'.match ($type) {
            BudgetType::EXPENSE => 'expense',
            BudgetType::INCOME => 'income',
        };

        // once() caches per closure *and* its captured variables, so $key keeps the sides apart
        return once(fn (): bool => (bool) Setting::get($key));
    }

    /** Flux badge color. */
    public function color(): string
    {
        return match ($this) {
            self::Normal => 'zinc',
            self::Warning => 'yellow',
            self::Critical => 'red',
        };
    }

    /** Heroicon — the shape differs per level, so it doesn't rely on colour alone. */
    public function icon(): ?string
    {
        return match ($this) {
            self::Normal => null,
            self::Warning => 'exclamation-triangle',
            self::Critical => 'exclamation-circle',
        };
    }

    public function label(): string
    {
        return __('budget-plan.utilization.'.$this->value);
    }
}
