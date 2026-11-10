<?php

use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Draft;
use App\Support\Budget\BudgetPlanCloner;
use App\Support\Budget\OpeningBalance;
use Cknow\Money\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * OP#652/OP#653: the Anfangsbestand — an estimate while drafting, replaced by the selected
 * accounts' real balance at the fiscal year's start once the plan is live.
 */
uses(DatabaseTransactions::class);

/** A transaction on $account; the konto PK isn't auto-increment, so ids are handed out per account. */
function openingTransaction(BankAccount $account, string $date, string $saldo): void
{
    static $ids = [];
    $ids[$account->id] = ($ids[$account->id] ?? 0) + 1;

    BankTransaction::factory()->create([
        'konto_id' => $account->id, 'id' => $ids[$account->id], 'date' => $date, 'valuta' => $date, 'saldo' => $saldo,
    ]);
}

function openingPlan(string $state = Draft::class, ?string $fyStart = '2026-04-01', ?string $estimate = '5000.00'): BudgetPlan
{
    $fiscalYear = $fyStart === null ? null : FiscalYear::factory()->create([
        'start_date' => $fyStart, 'end_date' => Date::parse($fyStart)->addYear()->subDay(),
    ]);

    return BudgetPlan::create([
        'state' => $state,
        'fiscal_year_id' => $fiscalYear?->id,
        'estimated_opening_balance' => $estimate === null ? null : Money::EUR($estimate, true),
    ]);
}

it('reads an account balance from the last saldo before the date, or the latest one', function (): void {
    $account = BankAccount::factory()->create();
    openingTransaction($account, '2026-03-30', '100.00');
    openingTransaction($account, '2026-03-31', '250.50');
    openingTransaction($account, '2026-04-01', '999.00');

    $balance = fn (?string $before): ?Money => OpeningBalance::balancesAt(collect([$account]), $before === null ? null : Date::parse($before))->get($account->id);

    expect($balance('2026-04-01'))->toEqual(Money::EUR(25050))
        ->and($balance(null))->toEqual(Money::EUR(99900))
        // nothing before the date: the imported history doesn't reach back that far
        ->and($balance('2026-01-01'))->toBeNull();
});

it('takes the fiscal year start as reference date only once it has arrived', function (): void {
    $this->travelTo('2026-10-20');

    expect(OpeningBalance::referenceDate(openingPlan(fyStart: '2026-04-01'))?->toDateString())->toBe('2026-04-01')
        ->and(OpeningBalance::referenceDate(openingPlan(fyStart: '2027-04-01')))->toBeNull()
        ->and(OpeningBalance::referenceDate(openingPlan(fyStart: null)))->toBeNull();
});

it('uses the estimate until the fiscal year has begun, then the selected accounts at its start', function (string $today, bool $usesActual): void {
    $this->travelTo($today);
    $giro = BankAccount::factory()->create();
    $kasse = BankAccount::factory()->create();
    $ignored = BankAccount::factory()->create();
    openingTransaction($giro, '2026-03-31', '5880.10');
    openingTransaction($giro, '2026-05-01', '7000.00');
    openingTransaction($kasse, '2026-03-15', '432.38');
    openingTransaction($ignored, '2026-03-31', '12000.00');

    // the plan's state doesn't matter, only the date
    $plan = openingPlan(Draft::class);
    $plan->bankAccounts()->sync([$giro->id, $kasse->id]);
    $opening = new OpeningBalance($plan->fresh());

    expect($opening->estimated())->toEqual(Money::EUR(500000))
        ->and($opening->actual())->toEqual(Money::EUR(631248))
        ->and($opening->breakdown()->pluck('balance')->all())->toEqual([Money::EUR(588010), Money::EUR(43238)])
        ->and($opening->usesActual())->toBe($usesActual)
        ->and($opening->effective())->toEqual($usesActual ? Money::EUR(631248) : Money::EUR(500000));
})->with([
    'before the fiscal year' => ['2026-03-31', false],
    'on its first day' => ['2026-04-01', true],
    'during it' => ['2026-10-20', true],
]);

it('keeps the estimate in a running fiscal year without accounts, and without a fiscal year', function (): void {
    $this->travelTo('2026-10-20');
    $account = BankAccount::factory()->create();
    openingTransaction($account, '2026-03-31', '100.00');

    $withoutAccounts = new OpeningBalance(openingPlan(Active::class));
    $withoutFiscalYear = openingPlan(Active::class, fyStart: null);
    $withoutFiscalYear->bankAccounts()->sync([$account->id]);

    expect($withoutAccounts->actual())->toBeNull()
        ->and($withoutAccounts->effective())->toEqual(Money::EUR(500000))
        ->and(new OpeningBalance($withoutFiscalYear->fresh())->effective())->toEqual(Money::EUR(500000));
});

it('keeps the estimate when the selected accounts have no history before the fiscal year start', function (): void {
    $this->travelTo('2026-10-20');
    $account = BankAccount::factory()->create();
    // the bank data only starts after the cut-off
    openingTransaction($account, '2026-04-01', '100.00');
    $plan = openingPlan();
    $plan->bankAccounts()->sync([$account->id]);
    $opening = new OpeningBalance($plan->fresh());

    expect($opening->actual())->toBeNull()
        ->and($opening->usesActual())->toBeFalse()
        ->and($opening->effective())->toEqual(Money::EUR(500000));
});

it('counts an account without history as 0 next to accounts with a known balance', function (): void {
    $this->travelTo('2026-10-20');
    $known = BankAccount::factory()->create();
    $opened_later = BankAccount::factory()->create();
    openingTransaction($known, '2026-03-31', '100.00');
    openingTransaction($opened_later, '2026-06-01', '50.00');
    $plan = openingPlan();
    $plan->bankAccounts()->sync([$known->id, $opened_later->id]);

    expect(new OpeningBalance($plan->fresh())->effective())->toEqual(Money::EUR(10000));
});

it('is unset when neither an estimate nor accounts are given', function (): void {
    expect(new OpeningBalance(openingPlan(estimate: null))->effective())->toBeNull();
});

it('reads an amendment\'s Anfangsbestand from its parent plan', function (): void {
    $parent = openingPlan(Active::class);
    $amendment = BudgetPlan::create(['state' => Draft::class, 'parent_plan_id' => $parent->id]);

    expect(new OpeningBalance($amendment)->estimated())->toEqual(Money::EUR(500000));
});

it('stores the estimate and the account selection from the editor\'s Saldo tab', function (): void {
    $this->actingAs(budgetManager());
    $this->travelTo('2026-10-20');
    $account = BankAccount::factory()->create(['name' => 'Girokonto Test']);
    openingTransaction($account, '2026-03-31', '5880.10');
    openingTransaction($account, '2026-05-01', '7000.00');
    $plan = openingPlan(estimate: null);
    $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::INCOME, 'position' => 0,
        'short_name' => 'E1', 'name' => 'Titel', 'value' => Money::EUR(100000),
    ]);

    $lw = Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->set('estimated_opening_balance', '1.500,50')
        ->set('bank_account_ids', [(string) $account->id])
        ->assertHasNoErrors();

    $plan->refresh();
    expect($plan->estimated_opening_balance)->toEqual(Money::EUR(150050))
        ->and($plan->bankAccounts->pluck('id')->all())->toBe([$account->id]);

    // the FY has begun: the account shows its balance at the FY start — but the planned result
    // still starts from the estimate (OP#653), the real balance only enters the view's results
    $lw->assertSee('Girokonto Test')
        ->assertSee('5.880,10 €')
        ->assertDontSee('7.000,00 €')
        ->assertSee(__('budget-plan.edit.opening-balance.selected-at', ['date' => '01.04.26']))
        ->assertViewHas('planned_result_text', '+2.500,50 €');

    // clearing the field removes the estimate instead of storing 0
    $lw->set('estimated_opening_balance', '');
    expect($plan->fresh()->estimated_opening_balance)->toBeNull();
});

it('signs a negative planned result with a real minus sign', function (): void {
    $this->actingAs(budgetManager());
    $plan = openingPlan(estimate: '100.00');
    $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Titel', 'value' => Money::EUR(30000),
    ]);

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertViewHas('planned_result_text', '−200,00 €')
        ->assertDontSee('-200,00 €');
});

it('shows today\'s balance in the editor while the fiscal year still lies ahead', function (): void {
    $this->actingAs(budgetManager());
    $this->travelTo('2026-10-20');
    $account = BankAccount::factory()->create();
    openingTransaction($account, '2026-05-01', '7000.00');

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => openingPlan(fyStart: '2027-04-01')->id])
        ->assertSee('7.000,00 €')
        ->assertSee(__('budget-plan.edit.opening-balance.selected-today'));
});

it('refuses account selections on a plan without a fiscal year', function (): void {
    $this->actingAs(budgetManager());
    $account = BankAccount::factory()->create();
    $plan = openingPlan(fyStart: null);

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertSee(__('budget-plan.edit.opening-balance.no-fiscal-year'))
        ->set('bank_account_ids', [(string) $account->id])
        ->assertSet('bank_account_ids', []);

    expect($plan->bankAccounts()->count())->toBe(0);
});

/**
 * The Saldo card's rows as [row => [text, estimated, linked]]: each row's text (tooltips dropped,
 * whitespace collapsed), whether it carries the "≈" mark and whether it links to the options.
 *
 * @return array<string, array{text: string, estimated: bool, linked: bool}>
 */
function saldoRows(string $html): array
{
    $card = Str::before(Str::after($html, 'data-summary="balance"'), 'data-flux-tab-group');
    $markers = [
        'opening' => 'data-opening-row', 'booked' => 'data-result="booked"', 'committed' => 'data-result="committed"',
        'current' => 'data-result="current"', 'planned' => 'data-result="planned"',
    ];
    $rows = [];
    foreach ($markers as $row => $marker) {
        if (! str_contains($card, $marker)) {
            continue;
        }
        $segment = Str::after($card, $marker);
        foreach ($markers as $next) {
            if ($next !== $marker && str_contains($segment, $next)) {
                $segment = Str::before($segment, $next);
            }
        }
        // tooltip bodies are rendered into the page; keep only what the row itself shows
        $visible = preg_replace('#<ui-(tooltip|dropdown)\b.*?</ui-\1>#su', ' ', $segment);
        $visible = preg_replace('#<span class="sr-only">.*?</span>#su', ' ', (string) $visible);
        $rows[$row] = [
            'text' => trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags('<x '.$visible), encoding: 'UTF-8')))),
            'estimated' => str_contains($segment, 'data-estimate-mark'),
            'linked' => str_contains($segment, 'data-opening-set'),
        ];
    }

    return $rows;
}

it('adds the Anfangsbestand in effect to the current result only, and the estimate to the Plan', function (string $today, ?string $estimate, array $expected): void {
    $this->actingAs(user());
    $this->travelTo($today);
    $account = BankAccount::factory()->create(['name' => 'Girokonto']);
    openingTransaction($account, '2026-03-31', '6312.48');
    $plan = openingPlan(Active::class, estimate: $estimate);
    $plan->bankAccounts()->sync([$account->id]);
    $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Titel', 'value' => Money::EUR(450000),
    ]);

    $rows = saldoRows(Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])->html());

    // nothing booked or committed yet: Gebucht/Beschlossen are bare differences (0), the current
    // result is the Anfangsbestand in effect alone
    expect(collect($rows)->map(fn (array $row): array => [$row['text'], $row['estimated']])->all())->toBe($expected);
})->with([
    'before the fiscal year: the estimate stands in, marked' => ['2026-03-01', '5000.00', [
        'opening' => ['Anfangsbestand 5.000,00 €', true],
        'booked' => ['Gebucht 0,00 €', false],
        'committed' => ['Beschlossen 0,00 €', false],
        'current' => ['Aktuelles Ergebnis +5.000,00 €', true],
        'planned' => ['Geplantes Ergebnis +500,00 €', false],
    ]],
    'once it has begun: actual for the current result, estimate for the plan' => ['2026-10-20', '5000.00', [
        'opening' => ['Anfangsbestand 6.312,48 €', false],
        'booked' => ['Gebucht 0,00 €', false],
        'committed' => ['Beschlossen 0,00 €', false],
        'current' => ['Aktuelles Ergebnis +6.312,48 €', false],
        'planned' => ['Geplantes Ergebnis +500,00 €', false],
    ]],
    'actual without an estimate: the plan starts from 0' => ['2026-10-20', null, [
        'opening' => ['Anfangsbestand 6.312,48 €', false],
        'booked' => ['Gebucht 0,00 €', false],
        'committed' => ['Beschlossen 0,00 €', false],
        'current' => ['Aktuelles Ergebnis +6.312,48 €', false],
        'planned' => ['Geplantes Ergebnis −4.500,00 €', false],
    ]],
]);

it('lists the accounts behind the actual Anfangsbestand on hover', function (): void {
    $this->actingAs(user());
    $this->travelTo('2026-10-20');
    $account = BankAccount::factory()->create(['name' => 'Girokonto']);
    openingTransaction($account, '2026-03-31', '6312.48');
    $plan = openingPlan(Active::class);
    $plan->bankAccounts()->sync([$account->id]);

    Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])
        ->assertSeeInOrder([__('budget-plan.view.summary.opening-breakdown-at', ['date' => '01.04.2026']), 'Girokonto', '6.312,48']);
});

it('links budget officers to the options while no Anfangsbestand is set', function (string $actor, ?string $estimate, string $text, bool $linked): void {
    $this->actingAs($actor());
    $this->travelTo('2026-10-20');
    $plan = openingPlan(Active::class, estimate: $estimate);

    $view = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id]);
    $row = saldoRows($view->html())['opening'];

    expect($row['text'])->toBe($text)
        ->and($row['linked'])->toBe($linked);
    $link = route('budget-plan.edit', ['plan_id' => $plan->id, 'tab' => 'balance']);
    expect(str_contains(Str::after($view->html(), 'data-summary="balance"'), $link))->toBe($linked);
})->with([
    'officer, nothing set: a gear link' => ['budgetManager', null, 'Anfangsbestand nicht hinterlegt', true],
    'officer, estimate set: the amount, no gear' => ['budgetManager', '5000.00', 'Anfangsbestand 5.000,00 €', false],
    'regular user, nothing set: plain text' => ['user', null, 'Anfangsbestand nicht hinterlegt', false],
    'regular user, estimate set: the amount only' => ['user', '5000.00', 'Anfangsbestand 5.000,00 €', false],
]);

it('shows no Anfangsbestand rows for an amendment', function (): void {
    $this->actingAs(user());
    $amendment = BudgetPlan::create(['state' => Draft::class, 'parent_plan_id' => openingPlan(Active::class)->id]);

    Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $amendment->id])
        ->assertDontSee('data-opening-row', escape: false);
});

it('copies the account selection but not the estimate when cloning a plan', function (): void {
    $account = BankAccount::factory()->create();
    $source = openingPlan();
    $source->bankAccounts()->sync([$account->id]);
    $target = BudgetPlan::create(['state' => Draft::class]);

    resolve(BudgetPlanCloner::class)->cloneInto($source, $target);

    $target->refresh();
    // the estimate belongs to the source's fiscal year
    expect($target->estimated_opening_balance)->toBeNull()
        ->and($target->bankAccounts->pluck('id')->all())->toBe([$account->id]);
});

it('reads the balances of several accounts in one query', function (): void {
    $giro = BankAccount::factory()->create();
    $kasse = BankAccount::factory()->create();
    $empty = BankAccount::factory()->create();
    openingTransaction($giro, '2026-03-30', '100.00');
    openingTransaction($giro, '2026-03-30', '120.00'); // same day: the later id wins
    openingTransaction($kasse, '2026-03-01', '40.00');
    openingTransaction($kasse, '2026-04-02', '99.00');

    DB::enableQueryLog();
    $rows = OpeningBalance::withBalances(collect([$giro, $kasse, $empty]), Date::parse('2026-04-01'));

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and($rows->pluck('balance')->all())->toEqual([Money::EUR(12000), Money::EUR(4000), null]);
});

it('refuses a malformed or oversized estimate instead of storing it', function (string $input): void {
    $this->actingAs(budgetManager());
    $plan = openingPlan();

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->set('estimated_opening_balance', $input)
        ->assertHasErrors('estimated_opening_balance');

    expect($plan->fresh()->estimated_opening_balance)->toEqual(Money::EUR(500000));
})->with([
    'letters' => ['abc'],
    'too large for the column' => ['10.000.000.000'],
]);

it('accepts a negative estimate written with the real minus sign', function (): void {
    $this->actingAs(budgetManager());
    $plan = openingPlan();

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->set('estimated_opening_balance', '−1.250,00 €')
        ->assertHasNoErrors();

    expect($plan->fresh()->estimated_opening_balance)->toEqual(Money::EUR(-125000));
});

it('keeps the active editor tab in the URL', function (): void {
    $this->actingAs(budgetManager());
    $plan = openingPlan();

    Livewire::withQueryParams(['tab' => 'balance'])
        ->test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertSet('editable', true)
        ->assertSet('tab', 'balance')
        ->set('tab', 'out')
        ->assertSet('tab', 'out');

    // an unknown tab falls back to the first one
    Livewire::withQueryParams(['tab' => 'nonsense'])
        ->test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertSet('tab', 'in');
});

it('lets a frozen plan change only its options', function (): void {
    $this->actingAs(budgetManager());
    $this->travelTo('2026-10-20');
    $account = BankAccount::factory()->create();
    openingTransaction($account, '2026-03-31', '800.00');
    $plan = openingPlan(Active::class);
    $item = $plan->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Titel', 'value' => Money::EUR(30000),
    ]);

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id])
        ->assertSet('tab', 'balance')
        ->set('estimated_opening_balance', '900')
        ->set('bank_account_ids', [(string) $account->id])
        ->assertHasNoErrors();

    $plan->refresh();
    expect($plan->estimated_opening_balance)->toEqual(Money::EUR(90000))
        ->and($plan->bankAccounts->pluck('id')->all())->toBe([$account->id]);

    // the titles and the metadata stay frozen, whatever the request asks for
    $editor = fn () => Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => $plan->id]);
    $editor()->call('addGroup', BudgetType::EXPENSE)->assertForbidden();
    $editor()->call('copyItem', $item->id)->assertForbidden();
    $editor()->set('organization', 'Neu')->assertForbidden();
    expect($plan->budgetItems()->count())->toBe(1)
        ->and($plan->fresh()->organization)->not->toBe('Neu');
});

it('refuses item actions on another plan\'s items', function (): void {
    $this->actingAs(budgetManager());
    $frozen = openingPlan(Active::class);
    $foreign = $frozen->budgetItems()->create([
        'is_group' => false, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A1', 'name' => 'Titel', 'value' => Money::EUR(30000),
    ]);

    $editor = Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => openingPlan()->id]);

    expect(fn () => $editor->call('copyItem', $foreign->id))->toThrow(ModelNotFoundException::class);

    expect($frozen->budgetItems()->count())->toBe(1);
});

it('keeps the options away from users who are no budget officers', function (): void {
    $this->actingAs(user());

    Livewire::test('pages::budget-plan.plan-edit', ['plan_id' => openingPlan(Active::class)->id])
        ->assertForbidden();
});

it('offers the options in the view\'s actions, linking to the Saldo tab', function (string $state): void {
    $this->actingAs(budgetManager());
    $plan = openingPlan($state);

    Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])
        ->assertSee(__('budget-plan.view.options'))
        ->assertSee(route('budget-plan.edit', ['plan_id' => $plan->id, 'tab' => 'balance']), escape: false);
})->with([
    'editable' => [Draft::class],
    'frozen' => [Active::class],
]);

it('greys the options action out for other finance users and hides it from everyone else', function (string $actor, bool $shown): void {
    $this->actingAs($actor());
    $plan = openingPlan(Active::class);

    $view = Livewire::test('pages::budget-plan.plan-view', ['plan_id' => $plan->id])
        ->assertDontSee(route('budget-plan.edit', ['plan_id' => $plan->id, 'tab' => 'balance']), escape: false);
    $shown
        ? $view->assertSee(__('budget-plan.view.options-not-allowed'))->assertSee(__('budget-plan.view.options'))
        : $view->assertDontSee(__('budget-plan.view.options-not-allowed'))->assertDontSee(__('budget-plan.view.options'));
})->with([
    'cash officer: disabled with a reason' => ['cashOfficer', true],
    'regular user: hidden' => ['user', false],
]);

it('prints an IBAN in groups of four', function (): void {
    expect(new BankAccount(['iban' => 'DE89370400440532013000'])->formattedIban())->toBe('DE89 3704 0044 0532 0130 00')
        ->and(new BankAccount(['iban' => null])->formattedIban())->toBeNull();
});
