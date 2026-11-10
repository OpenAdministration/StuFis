<?php

use App\Exceptions\LegacyJsonException;
use App\Models\Legacy\Expense;
use App\Models\Legacy\Project;
use App\Models\Setting;
use forms\FormTemplater;
use forms\projekte\auslagen\AuslagenHandler2;
use forms\projekte\PermissionHandler;
use framework\DBConnector;
use framework\file\FileHandler;
use framework\Singleton;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Receipt uploads in the Abrechnung say what they accept and fail with a readable message
 * instead of a technical error page (OP#602).
 */
uses(DatabaseTransactions::class);

beforeEach(function (): void {
    require_once base_path('legacy/lib/inc.all.php');
    // see BookingHistoryTest: the legacy DBConnector caches a PDO that a rollback makes stale
    new ReflectionProperty(Singleton::class, 'instances')->setValue(null, []);
});

afterEach(function (): void {
    $_FILES = [];
});

/** A draft Abrechnung its claimant may edit, on a project that takes Abrechnungen. */
function editableReceiptExpense(): Expense
{
    $project = Project::factory()->by(budgetManager())->create(['state' => 'ok-by-stura']);

    return Expense::factory()->create([
        'projekt_id' => $project->id,
        'state' => 'draft;2024-01-01 00:00:00;hhv;HHV',
        'created' => '2024-01-01 00:00:00;hhv;HHV',
    ]);
}

/**
 * Saves `$expense` with one new receipt `new_1` through the legacy handler and returns its JSON answer.
 *
 * @return array<string, mixed>
 */
function saveExpenseWithNewReceipt(Expense $expense): array
{
    $handler = new AuslagenHandler2([
        'pid' => $expense->projekt_id,
        'aid' => $expense->id,
        'action' => 'post',
        'mfunction' => 'updatecreate',
        'validated' => [
            'auslagen-id' => $expense->id,
            'etag' => $expense->etag,
            'version' => $expense->version,
            'auslagen-name' => 'Test',
            'zahlung_iban' => '',
            'zahlung_name' => 'Test',
            'zahlung_vwzk' => '',
            'address' => '',
            'belege' => ['new_1' => ['datum' => '', 'beschreibung' => 'Beleg']],
        ],
    ]);

    try {
        $handler->handlePost();
    } catch (LegacyJsonException $e) {
        return $e->content;
    }

    throw new RuntimeException('handlePost() did not answer');
}

it('answers an oversized legacy AJAX submit with a readable JSON message', function (): void {
    $this->actingAs(user())
        ->call('POST', '/rest/forms/auslagen/updatecreate', server: [
            'CONTENT_LENGTH' => FileHandler::maxRequestSize() + 1,
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ])
        ->assertStatus(413)
        ->assertJson([
            'success' => false,
            'title' => __('errors.upload.title'),
            'msg' => __('errors.upload.request-too-large', ['size' => FileHandler::formatFilesize(FileHandler::maxRequestSize())]),
            'reload' => false,
        ]);
});

it('shows an explanatory 413 page for an oversized regular submit', function (): void {
    $this->actingAs(user())
        ->call('POST', '/rest/forms/auslagen/updatecreate', server: [
            'CONTENT_LENGTH' => FileHandler::maxRequestSize() + 1,
        ])
        ->assertStatus(413)
        ->assertSee(__('errors.413.title'));
});

it('caps the per-file limit at both the application limit and PHP', function (): void {
    expect(FileHandler::maxFileSize(1024))->toBe(1024)
        ->and(FileHandler::maxFileSize())->toBe(UploadedFile::getMaxFilesize())
        ->and(FileHandler::maxFileSize())->toBeLessThanOrEqual(FileHandler::maxRequestSize());
});

it('renders the file field with its constraints and hint', function (): void {
    $templater = new FormTemplater(Mockery::mock(PermissionHandler::class));

    $html = $templater->getFileForm('', 0, 0, '', '', [], [
        'accept' => '.pdf',
        'data-upload-too-large' => "„x“ <b>'too large'</b>",
    ], 'Nur PDF');

    expect($html)
        ->toContain("accept='.pdf'")
        ->toContain("data-upload-too-large='„x“ &lt;b&gt;&#039;too large&#039;&lt;/b&gt;'")
        ->toContain("<p class='help-block upload-hint'>Nur PDF</p>");
});

it('takes the receipt limit from the instance setting, capped by PHP', function (): void {
    Setting::set('expense.receipt.max_size_mb', 1);
    $field = AuslagenHandler2::receiptUploadField();

    expect($field['attributes']['data-upload-max-size'])->toBe(FileHandler::maxFileSize(1024 * 1024))
        ->and($field['hint'])->toBe(__('errors.upload.hint', [
            'types' => 'PDF',
            'size' => FileHandler::formatFilesize(FileHandler::maxFileSize(1024 * 1024)),
        ]));
});

it('names the limit when PHP rejected a receipt as too large', function (): void {
    $_FILES['beleg_1'] = [
        'name' => ['scan.pdf'],
        'type' => [''],
        'tmp_name' => [''],
        'error' => [UPLOAD_ERR_INI_SIZE],
        'size' => [0],
    ];

    $result = new FileHandler(DBConnector::getInstance(), ['UPLOAD_WHITELIST' => 'pdf'])
        ->upload(1, 'beleg_1', null);

    expect($result['error'])->toContain(__('errors.upload.file-too-large', [
        'name' => 'scan.pdf',
        'size' => FileHandler::formatFilesize(FileHandler::maxFileSize(UPLOAD_MAX_SIZE)),
    ]));
});

it('refuses an oversized receipt before saving anything, keeping the form usable', function (): void {
    $expense = editableReceiptExpense();
    $this->actingAs(budgetManager());
    $_FILES['beleg_new_1'] = [
        'name' => ['<b>scan</b>.pdf'],
        'type' => [''],
        'tmp_name' => [''],
        'error' => [UPLOAD_ERR_INI_SIZE],
        'size' => [0],
    ];

    $answer = saveExpenseWithNewReceipt($expense);

    expect($answer['success'])->toBeFalse()
        ->and($answer['reload'])->toBeFalse()
        ->and($answer)->not->toHaveKey('redirect')
        ->and($answer['msg'])->toContain('&lt;b&gt;scan&lt;/b&gt;.pdf')
        ->and($expense->fresh()->etag)->toBe($expense->etag)
        ->and(DB::table('belege')->where('auslagen_id', $expense->id)->count())->toBe(0);
});

it('sends the user to the saved Abrechnung when a receipt fails after saving', function (): void {
    $expense = editableReceiptExpense();
    $this->actingAs(budgetManager());
    // passes the size/type preflight, but is no HTTP upload, so FileHandler::upload() refuses it
    $_FILES['beleg_new_1'] = [
        'name' => ['scan.pdf'],
        'type' => ['application/pdf'],
        'tmp_name' => [__FILE__],
        'error' => [UPLOAD_ERR_OK],
        'size' => [100],
    ];

    $answer = saveExpenseWithNewReceipt($expense);

    expect($answer['success'])->toBeFalse()
        ->and($answer['reload'])->toBe(5000)
        ->and($answer['redirect'])->toEndWith('projekt/'.$expense->projekt_id.'/auslagen/'.$expense->id)
        ->and(DB::table('belege')->where('auslagen_id', $expense->id)->count())->toBe(1);
});

it('reports size and type problems of a file before it is stored', function (): void {
    $_FILES['beleg_1'] = [
        'name' => ['big.pdf', 'notes.docx', 'ok.PDF', ''],
        'type' => ['', '', '', ''],
        'tmp_name' => ['', '', '', ''],
        'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE],
        'size' => [2048, 10, 10, 0],
    ];

    $errors = new FileHandler(DBConnector::getInstance(), ['UPLOAD_WHITELIST' => 'pdf', 'UPLOAD_MAX_SIZE' => 1024])
        ->preflightErrors('beleg_1');

    expect($errors)->toHaveCount(2)
        ->and($errors[0])->toContain('big.pdf')
        ->and($errors[1])->toBe(__('errors.upload.wrong-type', ['name' => 'notes.docx', 'types' => 'PDF']));
});
