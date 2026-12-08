<?php

// routes/breadcrumbs.php

// Note: Laravel will automatically resolve `Breadcrumbs::` without
// this import. This is nice for IDE syntax and refactoring.
use App\Models\BudgetItem;
use App\Models\BudgetPlan;
// This import is also not required, and you could replace `BreadcrumbTrail $trail`
//  with `$trail`. This is nice for IDE type checking and completion.
use App\Models\Legacy\BankAccount;
use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\Generator as BreadcrumbTrail;

/**
 *  legacy
 */

// Home
Breadcrumbs::for('legacy.dashboard', static function (BreadcrumbTrail $trail): void {
    $trail->push('Home', route('home'));
});

// Home — unknown paths land on the legacy catch-all; without a breadcrumb its 404 page failed to
// render outside production (missing-route-bound-breadcrumb-exception) and became a 500
Breadcrumbs::for('legacy.catch-all', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
});

// Home > TODOS
Breadcrumbs::for('legacy.todo.belege', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.todo'), route('legacy.todo.belege'));
});

Breadcrumbs::for('legacy.todo.hv', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.todo'), route('legacy.todo.belege'));
});

Breadcrumbs::for('legacy.todo.kv', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.todo'), route('legacy.todo.belege'));
});

Breadcrumbs::for('legacy.todo.kv.bank', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.todo'), route('legacy.todo.belege'));
});

// Home > Booking
Breadcrumbs::for('legacy.booking', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.booking.instruct'), route('legacy.booking'));
});

Breadcrumbs::for('legacy.booking.instruct', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.booking.instruct'), route('legacy.booking'));
});

Breadcrumbs::for('legacy.booking.text', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.booking.text'), route('legacy.booking'));
});

Breadcrumbs::for('legacy.booking.history', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.booking.history'), route('legacy.booking'));
});

// Home > Konto
Breadcrumbs::for('legacy.konto', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.konto.index'), route('legacy.konto'));
});

// Home > Konto > New
Breadcrumbs::for('bank-account.new', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto');
    $trail->push(__('general.breadcrumb.konto.new'), route('bank-account.new'));
});

// Home > Konto > Zahlung
Breadcrumbs::for('bank-account.transaction', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto');
    $trail->push(__('general.breadcrumb.konto.transaction'));
});

// Home > Konto > Import
Breadcrumbs::for('bank-account.import.manual', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto');
    $trail->push(__('general.breadcrumb.konto.import-csv'), route('bank-account.import.manual'));
});

// Home > Konto > Credentials
Breadcrumbs::for('legacy.konto.credentials', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto');
    $trail->push(__('general.breadcrumb.konto.credentials'), route('legacy.konto.credentials'));
});

// Home > Konto > Credentials
Breadcrumbs::for('legacy.konto.credentials.new', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto.credentials');
    $trail->push(__('general.breadcrumb.konto.credentials-new'), route('legacy.konto.credentials.new'));
});

// Home > Konto > Credentials > Login
Breadcrumbs::for('legacy.konto.credentials.login', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto.credentials');
    $trail->push(__('general.breadcrumb.konto.login'));
});

// Home > Konto > Credentials > TAN Mode
Breadcrumbs::for('legacy.konto.credentials.tan-mode', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto.credentials');
    $trail->push(__('general.breadcrumb.konto.tan-mode'));
});

// Home > Konto > Credentials > TAN Mode > TAN Medium
Breadcrumbs::for('legacy.konto.credentials.tan-medium', static function (BreadcrumbTrail $trail, $credential_id): void {
    $trail->parent('legacy.konto.credentials');
    $trail->push(__('general.breadcrumb.konto.tan-mode'), route('legacy.konto.credentials.tan-mode', $credential_id));
    $trail->push(__('general.breadcrumb.konto.tan-medium'));
});

// Home > Konto > Credentials > Löschen
Breadcrumbs::for('legacy.konto.credentials.delete', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.konto.credentials');
    $trail->push(__('general.breadcrumb.konto.credentials-delete'));
});

// Home > Konto > Credentials > Sepa
Breadcrumbs::for('legacy.konto.credentials.sepa', static function (BreadcrumbTrail $trail, $credential_id): void {
    $trail->parent('legacy.konto.credentials');
    $trail->push(__('general.breadcrumb.konto.sepa'), route('legacy.konto.credentials.sepa', $credential_id));
});

// Home > Konto > Credentials > Sepa > Neu
Breadcrumbs::for('legacy.konto.credentials.import-konto', static function (BreadcrumbTrail $trail, $credential_id, $shortIban): void {
    $trail->parent('legacy.konto.credentials.sepa', $credential_id);
    $trail->push(__('general.breadcrumb.konto.import-konto'));
});

// Home > Konto > Credentials > Sepa > Konto > Aktualisieren
Breadcrumbs::for('legacy.konto.credentials.import-transactions', static function (BreadcrumbTrail $trail, $credential_id, string $shortIban): void {
    $trail->parent('legacy.konto.credentials.sepa', $credential_id);
    // The TAN prompt runs under this route too, and its page says nothing about the account it
    // belongs to - so without this the person entering a TAN cannot see which account they are
    // importing. Falls back to the shortened IBAN from the URL for an account this installation
    // has not registered.
    $trail->push(BankAccount::findByShortIban($shortIban)?->name ?? $shortIban);
    $trail->push(__('general.breadcrumb.konto.import-transactions'));
});

// Home > Sitzung
Breadcrumbs::for('legacy.sitzung', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.sitzung'), route('legacy.sitzung'));
});

// Home > HHP
Breadcrumbs::for('legacy.hhp', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.budget-plan'), route('legacy.hhp'));
});

// Home > Haushaltspläne > Datev-Export
Breadcrumbs::for('datev.export', static function (BreadcrumbTrail $trail): void {
    $trail->parent('budget-plan.index');
    $trail->push(__('general.breadcrumb.datev-export'), route('datev.export'));
});

// Home > HHP > $hhp_id
Breadcrumbs::for('legacy.hhp.view', static function (BreadcrumbTrail $trail, $hhp_id): void {
    $trail->parent('legacy.hhp');
    $trail->push($hhp_id, route('legacy.hhp.view', $hhp_id));
});

// Home > HHP > $hhp_id > Titel-Details
Breadcrumbs::for('legacy.hhp.titel.view', static function (BreadcrumbTrail $trail, int $hhp_id, int $title_id): void {
    $trail->parent('legacy.hhp.view', $hhp_id);
    $trail->push(__('general.breadcrumb.hhp-title-details'), route('legacy.hhp.titel.view', [$hhp_id, $title_id]));
});

// Home > project > New
Breadcrumbs::for('project.create', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.project'));
    $trail->push(__('general.breadcrumb.project-new'), route('project.create'));
});

// Home > project > PID
Breadcrumbs::for('project.show', static function (BreadcrumbTrail $trail, $project_id): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.project').' '.$project_id, route('project.show', $project_id));
});

// Home > project > PID > Edit
Breadcrumbs::for('project.edit', static function (BreadcrumbTrail $trail, $project_id): void {
    $trail->parent('project.show', $project_id);
    $trail->push(__('general.breadcrumb.project-edit'), route('project.edit', $project_id));
});

// Home > project > PID > Edit
Breadcrumbs::for('legacy.expense.create', static function (BreadcrumbTrail $trail, $project_id): void {
    $trail->parent('project.show', $project_id);
    $trail->push(__('general.breadcrumb.new-expense'), route('legacy.expense.create', $project_id));
});

// Home > project > PID > Abrechnung > AID
Breadcrumbs::for('legacy.expense-long', static function (BreadcrumbTrail $trail, $project_id, $auslagen_id): void {
    $trail->parent('project.show', $project_id);
    $trail->push(__('general.breadcrumb.abrechnung').' '.$auslagen_id, route('legacy.expense', $auslagen_id));
});

// Home > project > PID > Abrechnung > AID > Bearbeiten
Breadcrumbs::for('legacy.expense.edit', static function (BreadcrumbTrail $trail, $project_id, $auslagen_id): void {
    $trail->parent('legacy.expense-long', $project_id, $auslagen_id);
    $trail->push(__('general.breadcrumb.expense-edit'));
});

// Home > project > PID > Abrechnung > AID > BelegePDF
Breadcrumbs::for('legacy.belege-pdf', static function (BreadcrumbTrail $trail, $project_id, $auslagen_id, $version): void {
    $trail->parent('legacy.expense-long', $project_id, $auslagen_id);
    $trail->push(__('general.breadcrumb.belege-pdf'));
});

// Home > project > PID > Abrechnung > AID > Zahlungsanweisung
Breadcrumbs::for('legacy.zahlungsanweisung-pdf', static function (BreadcrumbTrail $trail, $project_id, $auslagen_id, $version): void {
    $trail->parent('legacy.expense-long', $project_id, $auslagen_id);
    $trail->push(__('general.breadcrumb.zahlungsanweisung-pdf'));
});

// Home > project > PID > Abrechnung > AID > Beleg
Breadcrumbs::for('legacy.get-file', static function (BreadcrumbTrail $trail, $project_id, $auslagen_id, $version): void {
    $trail->parent('legacy.expense-long', $project_id, $auslagen_id);
    $trail->push(__('general.breadcrumb.belege-file'));
});

/**
 * not legacy
 */

// Home > Budget-Plans
Breadcrumbs::for('budget-plan.index', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.budget-plan'), route('budget-plan.index'));
});

// Home > Budget-Plans > ID  (an amendment's view instead nests under its PARENT plan's view —
// Home > Budget-Plans > Parent-Plan-ID > Nachtrag-ID — so the "Nachtrag ..." crumb is reachable
// as a step of its own rather than skipping straight from the plan index, OP#581 F4)
Breadcrumbs::for('budget-plan.view', static function (BreadcrumbTrail $trail, $plan_id): void {
    $plan = BudgetPlan::find($plan_id);

    if ($plan?->isAmendment()) {
        $trail->parent('budget-plan.view', $plan->parent_plan_id);
    } else {
        $trail->parent('budget-plan.index');
    }

    $label = $plan
        ? collect([$plan->label(), $plan->fiscalYear?->label()])->filter()->implode(' · ')
        : $plan_id;

    $trail->push($label, route('budget-plan.view', $plan_id));
});

// Home > Budget-Plans > ID
Breadcrumbs::for('budget-plan.edit', static function (BreadcrumbTrail $trail, $plan_id): void {
    $trail->parent('budget-plan.view', $plan_id);
    $trail->push(__('general.breadcrumb.budget-plan-edit'), route('budget-plan.edit', $plan_id));
});

// Home > Budget-Plans > Parent-Plan-ID > Nachtrag-ID > Bearbeiten — nests under the amendment's
// OWN view crumb (not the parent plan's), so "back one step" from the editor lands on the
// amendment's view, matching the in-page back button (OP#581 F4)
Breadcrumbs::for('budget-plan.amendment.edit', static function (BreadcrumbTrail $trail, $plan_id, $amendment_id): void {
    $trail->parent('budget-plan.view', $amendment_id);
    $trail->push(__('general.breadcrumb.budget-plan-amendment-edit'), route('budget-plan.amendment.edit', [$plan_id, $amendment_id]));
});

// Home > Budget-Plans > ID > [Gruppen] > Titel
Breadcrumbs::for('budget-plan.item.view', static function (BreadcrumbTrail $trail, $plan_id, string $item_id): void {
    $trail->parent('budget-plan.view', $plan_id);

    $item = BudgetItem::find($item_id);
    if ($item === null) {
        $trail->push($item_id, route('budget-plan.item.view', [$plan_id, $item_id]));

        return;
    }

    // parent groups (root → immediate parent) as unlinked crumbs — groups have no own page
    $ancestors = collect();
    for ($parent = $item->parent; $parent !== null; $parent = $parent->parent) {
        $ancestors->prepend($parent);
    }
    foreach ($ancestors as $ancestor) {
        $trail->push(collect([$ancestor->short_name, $ancestor->name])->filter()->implode(' · '));
    }

    $label = collect([$item->short_name, $item->name])->filter()->implode(' · ');
    $trail->push($label, route('budget-plan.item.view', [$plan_id, $item_id]));
});

// Home > Admin Interface
Breadcrumbs::for('config', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.config'), route('config'));
});

Breadcrumbs::for('changelog', static function (BreadcrumbTrail $trail): void {
    $trail->parent('legacy.dashboard');
    $trail->push(__('general.breadcrumb.changelog'), route('changelog'));
});

// Home > Budget-Plans > New budget plan
Breadcrumbs::for('budget-plan.create', static function (BreadcrumbTrail $trail): void {
    $trail->parent('budget-plan.index');
    $trail->push(__('budget-plan.create.headline'), route('budget-plan.create'));
});

// Home > Budget-Plans > New fiscal year
Breadcrumbs::for('fiscal-year.create', static function (BreadcrumbTrail $trail): void {
    $trail->parent('budget-plan.index');
    $trail->push(__('budget-plan.edit.add-fiscal-year'), route('fiscal-year.create'));
});

// Home > Budget-Plans > Fiscal year ID
Breadcrumbs::for('fiscal-year.edit', static function (BreadcrumbTrail $trail, $year_id): void {
    $trail->parent('budget-plan.index');
    $trail->push(__('budget-plan.fiscal-year').' '.$year_id, route('fiscal-year.edit', $year_id));
});
