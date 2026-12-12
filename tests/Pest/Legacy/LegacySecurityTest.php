<?php

use App\Models\Legacy\Expense;
use App\Models\Project;
use App\Models\User;
use forms\projekte\auslagen\AuslagenHandler2;
use framework\CSVBuilder;
use framework\render\EscFunc;
use framework\Singleton;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * Hardening of the legacy embed: CSRF on its state-changing routes, authorization on the PDF
 * routes that bypass the legacy router, and output escaping of user-controlled names.
 */
uses(DatabaseTransactions::class);

beforeEach(function (): void {
    require_once base_path('legacy/lib/inc.all.php');
    // see BookingHistoryTest: the legacy DBConnector caches a PDO that a rollback makes stale
    new ReflectionProperty(Singleton::class, 'instances')->setValue(null, []);
});

it('rejects a state-changing legacy request without the CSRF nonce', function (): void {
    $this->actingAs(budgetManager())
        ->post('/expenses/999999/delete')
        ->assertStatus(419);
});

it('passes a legacy request carrying the session token as nonce on to the route', function (): void {
    $this->actingAs(budgetManager())
        ->withSession(['_token' => 'known-token'])
        ->post('/expenses/999999/delete', ['nonce' => 'known-token'])
        ->assertNotFound();
});

it('refuses the payment order and receipts PDFs to users outside finance and the project', function (string $route, array $extra): void {
    $project = Project::factory()->by(budgetManager())->create(['org' => 'Other Committee']);
    $expense = Expense::factory()->create([
        'projekt_id' => $project->id,
        'state' => 'ok;2024-01-01 00:00:00;hhv;HHV',
        'created' => '2024-01-01 00:00:00;hhv;HHV',
    ]);

    $this->actingAs(user())
        ->get(route($route, ['projekt_id' => $project->id, 'auslagen_id' => $expense->id, 'version' => 1, ...$extra]))
        ->assertForbidden();
})->with([
    'payment order' => ['legacy.zahlungsanweisung-pdf', []],
    'payment order file' => ['legacy.zahlungsanweisung-pdf', ['file_name' => 'x.pdf']],
    'receipts' => ['legacy.belege-pdf', []],
    'receipts file' => ['legacy.belege-pdf', ['file_name' => 'x.pdf']],
]);

it('escapes the project name in legacy project links', function (): void {
    $renderer = new class extends EscFunc
    {
        public function link(string $name): string
        {
            return $this->projektLinkEscapeFunction(7, '2024-01-01', $name);
        }
    };

    expect($renderer->link('<img src=x onerror=alert(1)>'))
        ->not->toContain('<img')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;');
});

it('neutralizes spreadsheet formulas in user-supplied CSV text', function (string $input, string $expected): void {
    expect(CSVBuilder::neutralizeFormula($input))->toBe($expected);
})->with([
    ['=HYPERLINK("http://evil")', '\'=HYPERLINK("http://evil")'],
    ['+1+1', "'+1+1"],
    ['-2', "'-2"],
    ['@SUM(A1)', "'@SUM(A1)"],
    ['Material Sommerfest', 'Material Sommerfest'],
    ['', ''],
]);

it('lets only the claimant, their organisation or finance submit a draft expense', function (User $actor, bool $allowed): void {
    $project = Project::factory()->by(budgetManager())->create(['org' => 'Other Committee', 'state' => 'ok-by-stura']);
    $expense = Expense::factory()->create([
        'projekt_id' => $project->id,
        'state' => 'draft;2024-01-01 00:00:00;hhv;HHV',
        'created' => '2024-01-01 00:00:00;hhv;HHV',
    ]);
    $this->actingAs($actor);

    $handler = new AuslagenHandler2(['pid' => $project->id, 'aid' => $expense->id, 'action' => 'view']);

    expect($handler->state_change_possible('wip'))->toBe($allowed);
})->with([
    'claimant' => [fn (): User => budgetManager(), true],
    'finance (belege)' => [fn (): User => cashOfficer(), true],
    'unrelated user' => [fn (): User => user(), false],
]);
