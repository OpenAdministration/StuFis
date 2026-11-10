<?php

use App\Http\Controllers\Legacy\DeleteExpenses;
use App\Http\Controllers\Legacy\DeleteProject;
use App\Http\Controllers\Legacy\ExportController;
use App\Http\Controllers\Legacy\LegacyController;
use App\Http\Middleware\VerifyLegacyNonce;
use App\Models\Legacy\Expense;
use App\Models\Legacy\LegacyBudgetItem;
use App\Support\Csp\LegacyCspPreset;
use Illuminate\Support\Facades\Route;
use Spatie\Csp\AddCspHeaders;

// Legacy pages embed the old system via <iframe srcdoc> (inherits this page's CSP),
// so they run under a permissive policy (LegacyCspPreset) instead of the strict
// app-wide one. Route-level spatie middleware wins over the global web-group one.
Route::middleware(['auth', VerifyLegacyNonce::class, AddCspHeaders::class.':'.LegacyCspPreset::class])->name('legacy.')->group(function (): void {

    Route::get('menu/hv', [LegacyController::class, 'render'])->name('todo.hv');
    Route::get('menu/kv', [LegacyController::class, 'render'])->name('todo.kv');
    Route::get('menu/kv/exportBank', [LegacyController::class, 'render'])->name('todo.kv.bank');
    Route::get('menu/belege', [LegacyController::class, 'render'])->name('todo.belege');
    Route::get('menu/stura', [LegacyController::class, 'render'])->name('sitzung');
    Route::get('menu/{hhp_id?}/{sub}', [LegacyController::class, 'render'])->name('dashboard');
    // legacy hhp-picker needs that url schema as a easy forward - route names are here not usable :(
    Route::redirect('konto/{hhp_id}/new', '/bank-account/new');
    Route::get('konto/{hhp_id?}/{konto_id?}', [LegacyController::class, 'render'])->name('konto');
    // Every FinTS page posts back to its own URL: the new-credentials form targets
    // itself, and any action can interrupt with the TAN prompt, which posts to
    // request()->url() (FintsController::renderTanInput). The legacy router already
    // allows POST here ('method' => ['GET', 'POST'] on the credentials node, inherited
    // by its children), so these must accept POST too - otherwise the submit falls
    // through to the catch-all below and loses its route name.
    Route::match(['GET', 'POST'], 'konto/credentials', [LegacyController::class, 'render'])->name('konto.credentials');
    Route::match(['GET', 'POST'], 'konto/credentials/new', [LegacyController::class, 'render'])->name('konto.credentials.new');
    Route::any('konto/credentials/{credential_id}/login', [LegacyController::class, 'render'])->name('konto.credentials.login');
    Route::match(['GET', 'POST'], 'konto/credentials/{credential_id}/tan-mode', [LegacyController::class, 'render'])->name('konto.credentials.tan-mode');
    Route::match(['GET', 'POST'], 'konto/credentials/{credential_id}/tan-mode/{tan_mode_id}/medium', [LegacyController::class, 'render'])->name('konto.credentials.tan-medium');
    Route::match(['GET', 'POST'], 'konto/credentials/{credential_id}/sepa', [LegacyController::class, 'render'])->name('konto.credentials.sepa');
    // Ahead of the catch-all below, which would otherwise swallow "delete" as a short IBAN
    // and hand the request a route name meant for the statement import.
    Route::match(['GET', 'POST'], 'konto/credentials/{credential_id}/delete', [LegacyController::class, 'render'])->name('konto.credentials.delete');
    Route::match(['GET', 'POST'], 'konto/credentials/{credential_id}/{short_iban}', [LegacyController::class, 'render'])->name('konto.credentials.import-transactions');
    Route::match(['GET', 'POST'], 'konto/credentials/{credential_id}/{short_iban}/import', [LegacyController::class, 'render'])->name('konto.credentials.import-konto');
    Route::get('booking', [LegacyController::class, 'render'])->name('booking');
    Route::get('booking/{hhp_id}/instruct', [LegacyController::class, 'render'])->name('booking.instruct');
    Route::get('booking/{hhp_id}/text', [LegacyController::class, 'render'])->name('booking.text');
    Route::get('booking/{hhp_id}/history', [LegacyController::class, 'render'])->name('booking.history');
    Route::get('hhp', [LegacyController::class, 'render'])->name('hhp');
    Route::get('hhp/import', [LegacyController::class, 'render'])->name('hhp.import');
    Route::get('hhp/{hhp_id}', [LegacyController::class, 'render'])->name('hhp.view');
    Route::get('hhp/{hhp_id}/titel/{titel_id}', [LegacyController::class, 'render'])->name('hhp.titel.view');

    Route::get('projekt/{projekt_id}/auslagen/{auslagen_id}', [LegacyController::class, 'render'])->name('expense-long');
    Route::get('projekt/{projekt_id}/auslagen/{auslagen_id}/edit', [LegacyController::class, 'render'])->name('expense.edit');
    Route::get('projekt/{projekt_id}/auslagen', [LegacyController::class, 'render'])->name('expense.create');

    // hashes are random alphanumeric storage names; constraining them keeps `..` and `/` out of the storage path
    Route::get('files/get/{auslagen_id}/{beleg_id}/{hash}', [LegacyController::class, 'renderFile'])
        ->whereNumber('beleg_id')->whereAlphaNumeric('hash')->name('get-file');
    Route::get('auslagen/{auslagen_id}/{fileHash}/{filename}', [LegacyController::class, 'deliverFile'])
        ->whereAlphaNumeric('fileHash');

    Route::get('projekt/{projekt_id}/auslagen/{auslagen_id}/version/{version}/belege-pdf/{file_name?}',
        [LegacyController::class, 'belegePdf'])->name('belege-pdf');
    Route::get('projekt/{projekt_id}/auslagen/{auslagen_id}/version/{version}/zahlungsanweisung-pdf/{file_name?}',
        [LegacyController::class, 'zahlungsanweisungPdf'])->name('zahlungsanweisung-pdf');

    // short links
    Route::redirect('p/{projekt_id}', '/projekt/{projekt_id}');
    Route::redirect('a/{auslagen_id}', '/auslagen/{auslagen_id}');
    Route::get('auslagen/{auslagen_id}', static function ($auslage_id) {
        $auslage = Expense::findOrFail($auslage_id);

        return redirect()->to("projekt/$auslage->projekt_id/auslagen/$auslage->id");
    })->name('expense');
    Route::get('titel/{titel_id}', static function ($titel_id) {
        $item = LegacyBudgetItem::findOrFail($titel_id);
        $group = $item->budgetGroup;

        return redirect()->to("hhp/$group->hhp_id/titel/$item->id");
    })->name('budget-item');

    // "new" adapted stuff
    Route::get('download/hhp/{hhp_id}/{filetype}', [ExportController::class, 'budgetPlan']);
    Route::post('projekt/{projekt_id}/delete', DeleteProject::class)->name('projekt.delete');
    Route::post('expenses/{expenses_id}/delete', DeleteExpenses::class)->name('expenses.delete');

    // catch all
    Route::any('{path}', [LegacyController::class, 'render'])
        ->where('path', '.*')
        ->name('catch-all');
});
