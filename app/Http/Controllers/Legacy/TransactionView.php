<?php

namespace App\Http\Controllers\Legacy;

use App\Http\Controllers\Controller;
use App\Models\Legacy\BankAccount;
use App\Models\Legacy\BankTransaction;
use App\Models\User;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class TransactionView extends Controller
{
    public function view(int $account_id, int $transaction_id): Factory|View
    {
        // counterparty names, IBANs and purposes: same audience as the legacy konto pages (ref-finanzen)
        Gate::authorize('finance', User::class);

        $transaction = BankTransaction::where(['id' => $transaction_id, 'konto_id' => $account_id])->firstOrFail();
        $account = BankAccount::where(['id' => $account_id])->firstOrFail();
        $bookings = $transaction->bookings()->with('expensesReceiptPost.expensesReceipt')->get();
        // Bookings that aren't expense-backed (income, transfers, manual bookings) have no
        // belegposten/receipt, so this chain can be null — keep it nullable, the view guards it.
        $receiptsFromBookings = $bookings->keyBy('id')->map(fn ($booking) => $booking->expensesReceiptPost?->expensesReceipt);

        return view('legacy.transaction.view', [
            'transaction' => $transaction,
            'account' => $account,
            'bookings' => $bookings,
            'receiptsFromBookings' => $receiptsFromBookings,
        ]);
    }
}
