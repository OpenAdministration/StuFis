<?php

use App\Models\Legacy\BankAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

it('lets a cash officer open the new bank account page', function (): void {
    Livewire::actingAs(cashOfficer())->test('pages::new-banking-account')->assertSuccessful();
});

it('forbids users without the cash officer role to create a bank account', function (): void {
    $countBefore = BankAccount::count();

    Livewire::actingAs(user())->test('pages::new-banking-account')->assertForbidden();

    expect(BankAccount::count())->toBe($countBefore);
});
