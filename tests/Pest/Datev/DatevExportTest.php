<?php

use App\Exports\Datev\DatevExport;
use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\Models\Legacy\Booking;
use App\Models\Legacy\Expense;
use App\Models\Legacy\ExpenseReceipt;
use App\Models\Legacy\ExpenseReceiptPost;
use App\Models\Legacy\Project;
use App\States\BudgetPlan\Active;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

// DatevExport's accounting logic is private and wrapped around a deep legacy graph.
// Most tests pin the pieces that decide the numbers/dates in the export, driving them
// with in-memory model graphs (no DB) via reflection; the last one runs the real query.

function datevInvoke(DatevExport $export, string $method, array $args): mixed
{
    $ref = new ReflectionMethod($export, $method);

    return $ref->invoke($export, ...$args);
}

function datevExport(): DatevExport
{
    return new DatevExport(1, Date::parse('2024-01-01'), Date::parse('2024-12-31'));
}

function datevBooking(int $groupType, float $value): Booking
{
    // legacy group type 0 = income, 1 = expense → new BudgetType on the item itself
    $item = new BudgetItem;
    $item->budget_type = $groupType === 0 ? BudgetType::INCOME : BudgetType::EXPENSE;

    $booking = new Booking;
    $booking->value = $value;
    $booking->setRelation('budgetItem', $item);

    return $booking;
}

it('amount() flips the sign for income groups on payables and expense groups on receivables', function (): void {
    $export = datevExport();
    $expense = new Expense; // unused by amount(), but the signature requires it

    // payable (isReceivable = false): income group (type 0) is inverted, expense group (type 1) kept
    expect(datevInvoke($export, 'amount', [datevBooking(0, 100.0), false]))->toBe(-100.0)
        ->and(datevInvoke($export, 'amount', [datevBooking(1, 100.0),  false]))->toBe(100.0)
        // receivable (isReceivable = true): the inversion mirrors
        ->and(datevInvoke($export, 'amount', [datevBooking(0, 100.0), true]))->toBe(100.0)
        ->and(datevInvoke($export, 'amount', [datevBooking(1, 100.0), true]))->toBe(-100.0);
});

it('belegDate() uses the latest receipt date', function (): void {
    $expense = new Expense;
    $expense->setRelation('receipts', collect([
        new ExpenseReceipt(['datum' => '2024-01-05']),
        new ExpenseReceipt(['datum' => '2024-03-10']),
        new ExpenseReceipt(['datum' => '2024-02-01']),
    ]));

    expect(datevInvoke(datevExport(), 'belegDate', [$expense])->toDateString())->toBe('2024-03-10');
});

it('belegDate() falls back to the created audit-string date when no receipt has a date', function (): void {
    $expense = new Expense;
    $expense->setRelation('receipts', collect());
    $expense->created = '2024-06-01 12:30:00;42;Some User';

    expect(datevInvoke(datevExport(), 'belegDate', [$expense])->toDateString())->toBe('2024-06-01');
});

it('ledgerIban() returns a space-stripped valid IBAN, or null for invalid/empty', function (): void {
    $export = datevExport();

    $valid = new Expense;
    $valid->zahlung_iban = 'DE89 3704 0044 0532 0130 00';
    $invalid = new Expense;
    $invalid->zahlung_iban = 'DE00 1234';
    $empty = new Expense;
    $empty->zahlung_iban = '';

    expect(datevInvoke($export, 'ledgerIban', [$valid]))->toBe('DE89370400440532013000')
        ->and(datevInvoke($export, 'ledgerIban', [$invalid]))->toBeNull()
        ->and(datevInvoke($export, 'ledgerIban', [$empty]))->toBeNull();
});

/**
 * An expense on a fresh budget plan with one booked receipt post. Returns the plan id the
 * export is filtered by; booking.titel_id is the leaf's budget_item id.
 */
function datevBookedExpenseInNewPlan(string $bookedAt): int
{
    $fiscalYear = FiscalYear::create(['start_date' => '2024-01-01', 'end_date' => '2024-12-31']);
    $plan = BudgetPlan::create(['fiscal_year_id' => $fiscalYear->id, 'state' => Active::class]);
    $group = $plan->budgetItems()->create([
        'is_group' => true, 'budget_type' => BudgetType::EXPENSE, 'position' => 0,
        'short_name' => 'A', 'name' => 'Sachkosten', 'value' => Money::EUR(0),
    ]);
    $leaf = $plan->budgetItems()->create([
        'parent_id' => $group->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 0, 'short_name' => 'A1', 'name' => 'Material', 'value' => Money::EUR(10000),
    ]);

    $project = Project::factory()->by(budgetManager())->create(['state' => 'ok-by-stura']);
    $expense = Expense::factory()->create([
        'projekt_id' => $project->id,
        'state' => 'booked;2024-03-01 00:00:00;hhv;HHV',
        'created' => '2024-03-01 00:00:00;hhv;HHV',
    ]);
    $receipt = ExpenseReceipt::factory()->create(['auslagen_id' => $expense->id, 'datum' => '2024-03-01']);
    $post = ExpenseReceiptPost::factory()->create(['beleg_id' => $receipt->id]);

    $account = BankAccount::factory()->create();
    // konto's PK is the composite (id, konto_id), so the id is not auto-incremented
    BankTransaction::factory()->create(['id' => 1, 'konto_id' => $account->id]);

    Booking::create([
        'titel_id' => $leaf->id,
        'zahlung_id' => 1,
        'zahlung_type' => $account->id,
        'beleg_type' => 'belegposten',
        'beleg_id' => $post->id,
        'kostenstelle' => 0,
        'user_id' => budgetManager()->id,
        'timestamp' => $bookedAt,
        'comment' => 'Testbuchung',
        'value' => 50,
        'canceled' => 0,
    ]);

    return $plan->id;
}

it('selects and exports only the expenses booked on titles of the chosen budget plan', function (): void {
    Storage::fake('local');
    $planId = datevBookedExpenseInNewPlan('2024-03-02 10:00:00');
    datevBookedExpenseInNewPlan('2024-03-02 10:00:00'); // other plan, same period

    $export = new DatevExport($planId, Date::parse('2024-01-01'), Date::parse('2024-12-31'));

    expect($export->count())->toBe(1)
        ->and($export->preview())->toHaveCount(1);

    $path = $export->export();
    expect($path)->toBeString();
    Storage::disk('local')->assertExists($path);
});
