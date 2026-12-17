<?php

namespace Tests\Pest\Settings;

use App\Models\Setting;
use Livewire\Livewire;

// Keys the settings page persists. Snapshot them all so the shared, persisted
// DB is left exactly as it was found.
const SETTINGS_KEYS = [
    'mail_domain',
    'project.description.min_length',
    'project.description.max_length',
    'project.protocol_url.active',
    'project.protocol_url.label',
    'user.committees.mode',
    'user.committees.data',
    'tax.active',
    'tax.rates',
    'datev',
    'budget.utilization.warning_percent',
    'budget.utilization.critical_percent',
    'budget.utilization.expense',
    'budget.utilization.income',
];

beforeEach(function (): void {
    $this->snapshot = collect(SETTINGS_KEYS)
        ->mapWithKeys(fn (string $key): array => [$key => Setting::find($key)?->value])
        ->all();

    // Known-good baseline for the required text field so unrelated validation tests
    // aren't tripped up by whatever the shared DB happens to hold. Restored afterwards.
    Setting::set('mail_domain', 'open-administration.de');
});

afterEach(function (): void {
    foreach ($this->snapshot as $key => $value) {
        $value === null ? Setting::drop($key) : Setting::set($key, $value);
    }
});

it('forbids non-admins from opening the settings page', function (): void {
    Livewire::actingAs(user())
        ->test('pages::settings')
        ->assertForbidden();
});

it('forbids a non-admin finance officer from saving settings', function (): void {
    Livewire::actingAs(budgetManager())
        ->test('pages::settings')
        ->assertForbidden();
});

it('lets an admin open the settings page', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')->assertStatus(200);
});

it('persists changed settings on save', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->set('mailDomain', 'example.org')
        ->set('descMin', 10)
        ->set('descMax', -1)
        ->set('taxActive', true)
        ->set('committeesData', "Gremium A\nGremium B")
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('mail_domain'))->toBe('example.org')
        ->and(Setting::get('project.description.min_length'))->toBe(10)
        ->and(Setting::get('project.description.max_length'))->toBe(-1)
        ->and(Setting::get('tax.active'))->toBeTrue()
        ->and(Setting::get('user.committees.data'))->toBe(['Gremium A', 'Gremium B']);
});

it('trims and drops blank lines from the committee list', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->set('committeesData', "  Gremium A  \n\n   \n Gremium B \n")
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('user.committees.data'))->toBe(['Gremium A', 'Gremium B']);
});

it('rejects a maximum length below the minimum (unless -1)', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->set('descMin', 100)
        ->set('descMax', 50)
        ->call('save')
        ->assertHasErrors('descMax');

    // -1 is always allowed, even with a high minimum.
    Livewire::test('pages::settings')
        ->set('descMin', 100)
        ->set('descMax', -1)
        ->call('save')
        ->assertHasNoErrors();
});

it('rejects an empty mail domain', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->set('mailDomain', '')
        ->call('save')
        ->assertHasErrors('mailDomain');
});

it('persists the budget utilization thresholds', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->assertSet('utilizationWarning', (int) Setting::get('budget.utilization.warning_percent'))
        ->set('utilizationWarning', 110)
        ->set('utilizationCritical', 120)
        ->set('utilizationExpense', false)
        ->set('utilizationIncome', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('budget.utilization.warning_percent'))->toBe(110)
        ->and(Setting::get('budget.utilization.critical_percent'))->toBe(120)
        ->and(Setting::get('budget.utilization.expense'))->toBeFalse()
        ->and(Setting::get('budget.utilization.income'))->toBeTrue();
});

it('rejects a critical threshold that does not lie above the warning threshold', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->set('utilizationWarning', 150)
        ->set('utilizationCritical', 150)
        ->call('save')
        ->assertHasErrors(['utilizationCritical' => 'gt']);
});

it('rejects a warning threshold below 100 %', function (): void {
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->set('utilizationWarning', 90)
        ->set('utilizationCritical', 150)
        ->call('save')
        ->assertHasErrors(['utilizationWarning' => 'min']);
});

it('persists the receipt size limit within 1 to 40 MB', function (int $megabytes, bool $valid): void {
    $this->actingAs(adminUser());
    $before = (int) Setting::get('expense.receipt.max_size_mb');

    $page = Livewire::test('pages::settings')
        ->assertSet('receiptMaxSizeMb', $before)
        ->set('receiptMaxSizeMb', $megabytes)
        ->call('save');

    $valid
        ? $page->assertHasNoErrors()
        : $page->assertHasErrors(['receiptMaxSizeMb']);
    expect(Setting::get('expense.receipt.max_size_mb'))->toBe($valid ? $megabytes : $before);
})->with([
    'raised' => [25, true],
    'zero' => [0, false],
    'above the legacy cap' => [41, false],
]);

it('adds and removes tax rates and saves them sorted (OP#673)', function (): void {
    Setting::set('tax.rates', [7, 19]);
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->assertSet('taxRates', [7, 19])
        ->set('newTaxRate', '5.5')
        ->call('addTaxRate')
        ->assertHasNoErrors()
        ->assertSet('newTaxRate', '')
        ->call('removeTaxRate', 2)
        ->set('newTaxRate', '16')
        ->call('addTaxRate')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('tax.rates'))->toBe([5.5, 7, 16]);
});

it('rejects a tax rate that is a duplicate or out of range (OP#673)', function (string $rate): void {
    Setting::set('tax.rates', [7, 19]);
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->set('newTaxRate', $rate)
        ->call('addTaxRate')
        ->assertHasErrors('newTaxRate')
        ->assertSet('taxRates', [7, 19]);
})->with(['duplicate' => '7', 'zero' => '0', 'hundred' => '100', 'three decimals' => '7.125', 'empty' => '']);

it('shows the tax rate list only while the tax feature is on (OP#673)', function (): void {
    Setting::set('tax.active', false);
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->assertDontSee(__('settings.tax-rates.label'))
        ->set('taxActive', true)
        ->assertSee(__('settings.tax-rates.label'));
});

it('keeps at least one tax rate while the tax feature is on (OP#673)', function (): void {
    Setting::set('tax.active', true);
    Setting::set('tax.rates', [19]);
    $this->actingAs(adminUser());

    Livewire::test('pages::settings')
        ->assertSee(__('settings.tax-rates.last'))
        ->call('removeTaxRate', 0)
        ->assertSet('taxRates', [19])
        ->set('taxRates', [])
        ->call('save')
        ->assertHasErrors(['taxRates' => 'required']);

    expect(Setting::get('tax.rates'))->toBe([19]);
});
