<?php

namespace App\Support\Budget;

use App\Models\BudgetPlan;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use Carbon\Carbon;
use Cknow\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A plan's Anfangsbestand (OP#652/OP#653): the estimate entered while drafting, replaced by the
 * real balance of the plan's selected Konten/Kassen at the fiscal year's start once the fiscal
 * year has begun. Only the plan's own value counts — mounted sub-plans don't roll up, and an
 * amendment has none of its own, so it reads its parent's.
 */
class OpeningBalance
{
    private readonly BudgetPlan $plan;

    /** @var Collection<int, array{account: BankAccount, balance: Money|null}>|null */
    private ?Collection $breakdown = null;

    public function __construct(BudgetPlan $plan)
    {
        $this->plan = $plan->isAmendment() ? $plan->parentPlan : $plan;
    }

    /**
     * Each account's balance right before $before — the saldo of its newest transaction dated
     * earlier (by date, then id: the konto key is per account) — or its latest balance when $before
     * is null; one query for all of them, keyed by account id. An account without such a
     * transaction is missing: its imported history doesn't reach back that far.
     *
     * @param  Collection<int, BankAccount>  $accounts
     * @return Collection<int, Money>
     */
    public static function balancesAt(Collection $accounts, ?Carbon $before = null): Collection
    {
        if ($accounts->isEmpty()) {
            return collect();
        }

        $ranked = BankTransaction::query()
            ->select(['konto_id', 'saldo'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY konto_id ORDER BY date DESC, id DESC) AS newest')
            ->whereIn('konto_id', $accounts->pluck('id'))
            ->when($before instanceof Carbon, fn ($query) => $query->whereDate('date', '<', $before))
            ->toBase();

        return DB::query()->fromSub($ranked, 'ranked')
            ->where('newest', 1)
            ->pluck('saldo', 'konto_id')
            ->map(fn (string $saldo): Money => Money::EUR($saldo, true));
    }

    /**
     * Pair each account with its balancesAt() $before (null where unknown), in the given order.
     *
     * @param  Collection<int, BankAccount>  $accounts
     * @return Collection<int, array{account: BankAccount, balance: Money|null}>
     */
    public static function withBalances(Collection $accounts, ?Carbon $before = null): Collection
    {
        $balances = self::balancesAt($accounts, $before);

        return $accounts->map(fn (BankAccount $account): array => [
            'account' => $account,
            'balance' => $balances->get($account->id),
        ])->values();
    }

    /**
     * The date the editor shows account balances for: the fiscal year's start once it has
     * arrived, null ("today") while it still lies ahead or the plan has no fiscal year.
     */
    public static function referenceDate(BudgetPlan $plan): ?Carbon
    {
        $start = $plan->fiscalYear?->start_date;

        return $start !== null && $start->lte(today()) ? $start : null;
    }

    public function estimated(): ?Money
    {
        return $this->plan->estimated_opening_balance;
    }

    /** The plan whose Anfangsbestand this is (an amendment's parent). */
    public function plan(): BudgetPlan
    {
        return $this->plan;
    }

    /** The fiscal year's start — the cut-off for the real balance — or null without a fiscal year. */
    public function date(): ?Carbon
    {
        return $this->plan->fiscalYear?->start_date;
    }

    /**
     * Each selected account's balance at the fiscal year's start (null where its history doesn't
     * reach back that far); empty without a fiscal year or without selected accounts.
     *
     * @return Collection<int, array{account: BankAccount, balance: Money|null}>
     */
    public function breakdown(): Collection
    {
        if ($this->breakdown instanceof Collection) {
            return $this->breakdown;
        }

        $date = $this->date();

        return $this->breakdown = $date instanceof Carbon
            ? self::withBalances($this->plan->bankAccounts()->orderBy('id')->get(), $date)
            : collect();
    }

    /**
     * The selected accounts' summed balance at the fiscal year's start. Null when none of them
     * has a known balance then — e.g. the bank data starts after it — so the estimate stays in
     * effect instead of a made-up 0. An account without history next to known ones counts as 0.
     */
    public function actual(): ?Money
    {
        $known = $this->breakdown()->pluck('balance')->filter();

        return $known->isEmpty()
            ? null
            : $known->reduce(fn (Money $sum, Money $balance): Money => $sum->add($balance), Money::EUR(0));
    }

    /** Whether the real balance has replaced the estimate: the fiscal year has begun and there are accounts to read. */
    public function usesActual(): bool
    {
        return $this->date()?->lte(today()) === true
            && $this->actual() instanceof Money;
    }

    /** The Anfangsbestand in effect — the real one once usesActual(), else the estimate (null: none set). */
    public function effective(): ?Money
    {
        return $this->usesActual() ? $this->actual() : $this->estimated();
    }
}
