<?php

namespace Tests\Pest\Project;

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\Models\Legacy\ExpenseReceiptPost;
use App\Models\LegalBasis;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\States\BudgetPlan\Active;
use Carbon\Carbon;
use Cknow\Money\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->budgetPlan = coveringPlan(now()->startOfYear(), now()->endOfYear());
    $this->actingAs(user());
});

it('can render the create project page', function (): void {
    Livewire::test('pages::project.edit-project')
        ->assertStatus(200)
        ->assertSet('isNew', true)
        ->assertCount('posts', 1);
});

it('can create a new project', function (): void {
    Storage::fake('projects');
    // Real %PDF- magic bytes, padded to 500 KB: the upload passes the
    // ContentMatchesExtension rule while keeping the asserted size exact.
    $file = UploadedFile::fake()->createWithContent(
        'document.pdf',
        '%PDF-'.str_repeat('0', 500 * 1024 - 5),
    );

    Livewire::test('pages::project.edit-project')
        ->set('name', 'Test Project')
        // Must resolve under the `email:rfc,dns` rule; example.com (RFC 2606) has no MX.
        ->set('responsible', 'test@open-administration.de')
        ->set('org', 'Test Org')
        ->set('beschreibung', 'This is a description that is long enough for validation.')
        ->set('dateRange', ['start' => now()->format('Y-m-d'), 'end' => now()->addDays(5)->format('Y-m-d')])
        ->set('budget_plan_id', $this->budgetPlan->id)

        ->set('posts.0.name', 'First Post')
        ->set('posts.0.einnahmen', Money::EUR(0))
        ->set('posts.0.ausgaben', Money::EUR(10000)) // 100.00 EUR

        ->set('newAttachments', [$file])
        ->call('saveAs', 'draft')
        ->assertHasNoErrors();

    $project = Project::where('name', 'Test Project')->first();
    expect($project)->not->toBeNull()
        ->and($project->state->getValue())->toBe('draft')
        ->and($project->posts)->toHaveCount(1)
        ->and($project->attachments)->toHaveCount(1);

    // Regression guard for the production "Unable to retrieve the file_size for
    // file at location: livewire-tmp/..." error: store() moves the temp file, so
    // the attachment metadata must be captured *before* the move. Assert the row
    // is fully populated and the stored file landed at the recorded path.
    $attachment = $project->attachments->first();
    expect($attachment->name)->toBe('document.pdf')
        ->and($attachment->size)->toBe(500 * 1024)
        ->and($attachment->mime_type)->toBe('application/pdf')
        ->and($attachment->path)->toStartWith("projects/{$project->id}/")
        ->and($attachment->path)->toEndWith('.pdf');
});

it('can load an existing project for editing', function (): void {
    $project = Project::factory()->by(user())->create([
        'name' => 'Existing Project',
    ]);
    $project->posts()->create([
        'name' => 'Existing Post',
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(5000),
        'bemerkung' => 'This is a description that is long enough for validation.',
    ]);

    Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->assertSet('name', 'Existing Project')
        ->assertCount('posts', 1)
        ->assertSet('posts.0.name', 'Existing Post');
});

/**
 * Regression guard for the legal-basis (recht) save bug.
 *
 * A migration renamed the column `recht-additional` -> `recht_additional`, but the
 * approvalRules() in the state classes kept the old hyphenated key and Draft's
 * `exists:` rule pointed at a non-existent `App\Models\Legacy\LegalBase` model.
 * As a result the additional field was silently dropped by $validator->validate()
 * (no rule matched the data key) and picking a legal basis in draft state threw an
 * SQL error against a missing table. Both must round-trip through a save.
 */
it('persists the legal basis (recht) and its additional field', function (): void {
    $this->actingAs(adminUser());

    LegalBasis::firstOrCreate(['slug' => 'test-basis'], [
        'label' => 'Test Basis',
        'label_additional' => 'Reference number',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $project = Project::factory()->by(adminUser())->create([
        'name' => 'Recht Project',
        // Must resolve under the `email:rfc,dns` rule on save.
        'responsible' => 'test@open-administration.de',
    ]);
    $project->posts()->create([
        'name' => 'Existing Post',
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(5000),
        'bemerkung' => 'This is a description that is long enough for validation.',
    ]);

    Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->set('recht', 'test-basis')
        ->set('recht_additional', 'INV-2026-001')
        ->call('saveAs', 'draft')
        ->assertHasNoErrors();

    $project->refresh();
    expect($project->recht)->toBe('test-basis')
        ->and($project->recht_additional)->toBe('INV-2026-001');
});

/**
 * Regression guard for the protocol link save bug: the state rules keyed the
 * field as `protocol`, but the data/column is `protokoll`, so $validator->validate()
 * dropped it and the value was never persisted.
 */
it('persists the protocol link', function (): void {
    $project = Project::factory()->by(user())->create([
        'name' => 'Protocol Project',
        'responsible' => 'test@open-administration.de',
    ]);
    $project->posts()->create([
        'name' => 'Existing Post',
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(5000),
        'bemerkung' => 'This is a description that is long enough for validation.',
    ]);

    Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->set('protokoll', 'https://example.com/protocol-2026')
        ->call('saveAs', 'draft')
        ->assertHasNoErrors();

    expect($project->refresh()->protokoll)->toBe('https://example.com/protocol-2026');
});

/**
 * Regression guard for the "Call to a member function isZero() on string" error.
 *
 * The budget table binds <x-money-input wire:model.live.blur="posts.N.einnahmen">,
 * so the browser sends the formatted *string*, and the sibling field's
 * :disabled="!...->isZero()" calls a Money method on it during re-render.
 * This stays safe only while the MoneySynth hydrates nested Money array values,
 * so we assert the type survives string updates across the relevant flows.
 */
it('keeps money post fields as Money after string wire:model updates', function (): void {
    $project = Project::factory()->by(user())->create(['name' => 'Money Repro']);
    $project->posts()->create([
        'name' => 'Existing Post',
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(5000),
        'bemerkung' => 'This is a description that is long enough for validation.',
    ]);

    $component = Livewire::test('pages::project.edit-project', ['project_id' => $project->id]);

    // The browser sends the formatted string, not a Money object.
    $component->set('posts.0.einnahmen', '50,00 €')->assertOk();
    expect($component->get('posts.0.einnahmen'))->toBeInstanceOf(Money::class);

    // Cleared field, cross-field update, and a freshly added row must all stay Money.
    $component->set('posts.0.einnahmen', '')->assertOk();
    $component->set('name', 'Renamed')->assertOk();
    expect($component->get('posts.0.einnahmen'))->toBeInstanceOf(Money::class);

    $component->call('addEmptyPost')->set('posts.1.einnahmen', '12,34 €')->assertOk();
    expect($component->get('posts.1.einnahmen'))->toBeInstanceOf(Money::class);
});

/**
 * Regression guard for the production "Call to a member function getAmount() on string".
 *
 * Livewire's JS diff consolidates an update into the parent when every child changed
 * (touching a field in every post row does that, which is why it only ever showed up on
 * projects with several posts). The consolidated payload carries no per-leaf synth
 * metadata, so MoneySynth never runs and the raw input strings land in $posts — the
 * view then calls ->isZero() on a string and the validator ->getAmount().
 */
it('survives a consolidated posts update carrying raw money strings', function (): void {
    $project = Project::factory()->by(user())->create([
        'name' => 'Consolidated Update',
        'responsible' => 'test@open-administration.de',
    ]);
    foreach (['First Post', 'Second Post'] as $name) {
        $project->posts()->create([
            'name' => $name,
            'einnahmen' => Money::EUR(0),
            'ausgaben' => Money::EUR(5000),
            'bemerkung' => 'This is a description that is long enough for validation.',
        ]);
    }

    $component = Livewire::test('pages::project.edit-project', ['project_id' => $project->id]);

    // What the browser sends once the diff consolidates: the whole array, money as strings.
    $component->set('posts', collect($component->get('posts'))->map(fn (array $post): array => [
        ...$post,
        'einnahmen' => '0,00 €',
        'ausgaben' => '1.234,50 €',
    ])->all())->assertOk();

    expect($component->get('posts.0.ausgaben'))->toBeInstanceOf(Money::class)
        ->and($component->get('posts.1.einnahmen'))->toBeInstanceOf(Money::class);

    $component->call('saveAs', 'draft')->assertHasNoErrors();

    // The amounts must survive verbatim: parsing the display string elsewhere (the
    // MoneyCast, under a non-German locale) would read "1.234,50" as 1.23 EUR.
    expect($project->refresh()->posts->pluck('ausgaben')->map->getAmount()->all())
        ->toBe(['123450', '123450']);
});

it('can add and remove posts', function (): void {
    Livewire::test('pages::project.edit-project')
        ->assertCount('posts', 1)
        ->call('addEmptyPost')
        ->assertCount('posts', 2)
        ->call('removePost', 1)
        ->assertCount('posts', 1);
});

it('reorders posts by drag and persists the order', function (): void {
    $project = Project::factory()->by(user())->create([
        'name' => 'Sortable Project',
        'responsible' => 'test@open-administration.de',
    ]);
    foreach (['First', 'Second', 'Third'] as $name) {
        $project->posts()->create([
            'name' => $name,
            'einnahmen' => Money::EUR(0),
            'ausgaben' => Money::EUR(5000),
            'bemerkung' => 'This is a description that is long enough for validation.',
        ]);
    }

    $component = Livewire::test('pages::project.edit-project', ['project_id' => $project->id]);

    // wire:sort hands over the dragged row's key and the index it was dropped at.
    $component->call('sortPosts', '2', 0)->assertOk();

    expect(collect($component->get('posts'))->pluck('name')->all())
        ->toBe(['Third', 'First', 'Second']);

    $component->call('saveAs', 'draft')->assertHasNoErrors();

    // Project::posts() orders by `position`, so a reload must keep the dragged order.
    expect($project->refresh()->posts->pluck('name')->all())
        ->toBe(['Third', 'First', 'Second']);
});

// Older projects have the same position on all posts, the id has to decide then (OP#679). The
// clause itself is checked, as the database may return ties in id order by chance.
it('orders posts with the same position by id', function (): void {
    $orders = Project::factory()->by(user())->create()->posts()->getQuery()->getQuery()->orders;

    expect(array_column($orders, 'column'))->toBe(['position', 'id']);
});

it('ignores a sort for a row that is no longer there', function (): void {
    Livewire::test('pages::project.edit-project')
        ->assertCount('posts', 1)
        ->call('sortPosts', '7', 0)
        ->assertOk()
        ->assertCount('posts', 1);
});

/**
 * Regression guard for validation errors being collapsed into a single banner.
 *
 * saveAs() caught ValidationException together with real save failures and reported
 * `$e->getMessage()`, which is only ever the *first* message — every other field error
 * was dropped. Errors must land on the field that caused them, under the property name
 * the view binds (getValues() renames some of them on the way into the validator).
 */
it('reports validation errors on the fields that caused them', function (): void {
    $project = Project::factory()->by(user())->create(['name' => 'Invalid Project']);
    $project->posts()->create([
        'name' => 'Existing Post',
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(5000),
        'bemerkung' => 'This is a description that is long enough for validation.',
    ]);

    Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->set('name', '')
        ->set('org', '')
        // both dates missing: the picker binds `dateRange`, the rules key `date_start`/`date_end`
        ->set('dateRange', ['start' => null, 'end' => null])
        ->set('posts.0.name', '')
        ->call('saveAs', 'wip')
        // every failing field is marked, not just the first one
        ->assertHasErrors(['name', 'org', 'dateRange', 'posts.0.name'])
        // and the banner still points at them
        ->assertHasErrors('save');
});

it('reports an upload error on the upload field, not under its validator key', function (): void {
    Storage::fake('projects');
    // .txt is not in ProjectAttachment::allowedExtensions(), so the extension gate rejects it.
    $file = UploadedFile::fake()->createWithContent('notes.txt', 'plain text');

    Livewire::test('pages::project.edit-project')
        ->set('newAttachments', [$file])
        ->call('saveAs', 'draft')
        // the rules key is `uploads.0`; the form binds `newAttachments`
        ->assertHasErrors('newAttachments.0');
});

it('prevents saving if version has changed (optimistic locking)', function (): void {
    $project = Project::factory()->by(user())->create(['version' => 1]);

    $component = Livewire::test('pages::project.edit-project', ['project_id' => $project->id]);

    // Simulate another user updating the project in the background
    $project->increment('version');

    $component->set('name', 'Updated Name')
        ->call('saveAs', 'draft')
        ->assertHasErrors(['save']);

    expect($project->refresh()->name)->not->toBe('Updated Name');
});

it('rejects saving a project that violates the state rules', function (): void {
    // A brand-new project has empty required fields, so applying it (transition to
    // the 'wip'/Applied state, whose basicRules mark name/org/dates/etc. required)
    // must fail validation and persist nothing.
    $countBefore = Project::count();

    Livewire::test('pages::project.edit-project')
        ->set('budget_plan_id', $this->budgetPlan->id)
        ->call('saveAs', 'wip')
        ->assertHasErrors();

    expect(Project::count())->toBe($countBefore);
});

/**
 * A budget plan (new structure) whose fiscal year covers the given range, projected by the
 * legacy haushaltsplan view as an active plan so relatedBudgetPlan() sees it.
 */
function coveringPlan(Carbon $start, Carbon $end): BudgetPlan
{
    $fiscalYear = FiscalYear::create(['start_date' => $start, 'end_date' => $end]);

    return BudgetPlan::create(['fiscal_year_id' => $fiscalYear->id, 'state' => Active::class]);
}

/**
 * Create a budget Titel (with its enclosing group) under a plan, so that the same titel_nr can
 * be reproduced across plans to exercise cross-plan mapping. The group makes the leaf reachable
 * through the legacy haushaltsplan -> gruppen -> titel views.
 */
function budgetItem(BudgetPlan $plan, string $titelNr, string $name): BudgetItem
{
    $group = BudgetItem::factory()->create([
        'budget_plan_id' => $plan->id,
        'is_group' => true,
        'budget_type' => BudgetType::EXPENSE,
        'name' => 'Gruppe '.$titelNr,
        'short_name' => 'G'.$titelNr,
    ]);

    return BudgetItem::factory()->create([
        'budget_plan_id' => $plan->id,
        'is_group' => false,
        'parent_id' => $group->id,
        'budget_type' => BudgetType::EXPENSE,
        'name' => $name,
        'short_name' => $titelNr,
        'value' => 1000,
    ]);
}

/**
 * Record an expenditure (in EUR) against a project post via a receipt post, so
 * ProjectPost::expendedSum() reports it as spent.
 */
function spendOnPost(int $postId, float $euros): void
{
    // expendedSum() only sums beleg_posten by projekt_posten_id, so the receipt
    // (beleg_id) just needs to be a non-null value here.
    $erp = new ExpenseReceiptPost(['projekt_posten_id' => $postId, 'ausgaben' => $euros, 'einnahmen' => 0]);
    $erp->beleg_id = 1;
    $erp->short = random_int(1, 30000);
    $erp->save();
}

it('prefills a fresh draft when copying a project', function (): void {
    $item = budgetItem($this->budgetPlan, '5000', 'Material');
    Storage::fake('local');
    // Unique name so the assertions stay stable on the persistent test database.
    $sourceName = 'Source Project '.uniqid();
    $source = Project::factory()->by(user())->create([
        'name' => $sourceName,
        'responsible' => 'test@open-administration.de',
    ]);
    $source->posts()->create([
        'name' => 'Post A', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(0), 'ausgaben' => Money::EUR(10000), 'titel_id' => $item->id,
    ]);
    $source->posts()->create([
        'name' => 'Post B', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(5000), 'ausgaben' => Money::EUR(0), 'titel_id' => $item->id,
    ]);
    $sourcePath = 'projects/'.$source->id.'/orig.pdf';
    Storage::put($sourcePath, 'PDF-CONTENT');
    $source->attachments()->create([
        'path' => $sourcePath, 'name' => 'orig.pdf', 'mime_type' => 'application/pdf', 'size' => 1234,
    ]);

    $component = Livewire::test('pages::project.edit-project', ['sourceId' => $source->id, 'sourceKind' => 'copy'])
        ->assertSet('isNew', true)
        ->assertSet('sourceKind', 'copy')
        // The copy stays in the source's own budget plan.
        ->assertSet('budget_plan_id', $source->relatedBudgetPlan()->id)
        ->assertCount('posts', 2);

    expect($component->get('name'))->toBe($sourceName.' (Kopie)');
    foreach ($component->get('posts') as $post) {
        expect($post)->not->toHaveKey('id')
            ->and($post['titel_id'])->toBe($item->id)
            ->and($post['readonly'])->toBeFalse();
    }

    // Saving must create a second, distinct project (not touch the source).
    $component->call('saveAs', 'draft')->assertHasNoErrors();
    $copy = Project::where('name', $sourceName.' (Kopie)')->sole();
    expect($copy->id)->not->toBe($source->id)
        ->and($copy->posts)->toHaveCount(2)
        // The copy keeps a backlink to its source.
        ->and($copy->source_id)->toBe($source->id)
        ->and($copy->source_kind)->toBe('copy')
        ->and($copy->sourceProject->id)->toBe($source->id);

    // The attachment is duplicated into the copy's own storage; the source stays intact.
    $copyAttachment = $copy->attachments->sole();
    expect($copyAttachment->name)->toBe('orig.pdf')
        ->and($copyAttachment->path)->not->toBe($sourcePath);
    Storage::assertExists($copyAttachment->path);
    Storage::assertExists($sourcePath);
});

it('forbids creating from leftovers unless the project is terminated', function (): void {
    $source = Project::factory()->by(user())->withState('draft')->create();

    Livewire::test('pages::project.edit-project', ['sourceId' => $source->id, 'sourceKind' => 'leftovers'])
        ->assertForbidden();
});

it('carries remaining amounts and remaps titel when creating from leftovers', function (): void {
    $oldItem = budgetItem($this->budgetPlan, '6000', 'Reise');
    $newPlan = coveringPlan(now()->addYear()->startOfYear(), now()->addYear()->endOfYear());
    $newItem = budgetItem($newPlan, '6000', 'Reise');

    $source = Project::factory()->by(user())->withState('terminated')->create(['name' => 'Old Project']);
    $post = $source->posts()->create([
        'name' => 'Travel', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(0), 'ausgaben' => Money::EUR(10000), 'titel_id' => $oldItem->id,
    ]);
    // 30.00 EUR already spent of the 100.00 EUR -> 70.00 EUR remaining.
    spendOnPost($post->id, 30);

    $component = Livewire::test('pages::project.edit-project', ['sourceId' => $source->id, 'sourceKind' => 'leftovers'])
        ->assertSet('isNew', true)
        ->assertSet('budget_plan_id', $newPlan->id)
        // Backlink to the source is tracked for persistence.
        ->assertSet('sourceId', $source->id)
        ->assertSet('sourceKind', 'leftovers')
        ->assertCount('posts', 1);

    $carried = $component->get('posts')[0];
    expect($carried['titel_id'])->toBe($newItem->id)
        ->and($carried['titel_id'])->not->toBe($oldItem->id)
        ->and($carried['ausgaben']->getAmount())->toBe('7000');
});

it('empties titel when no match exists in the target plan on leftovers', function (): void {
    $oldItem = budgetItem($this->budgetPlan, '7000', 'Sonstiges');
    $newPlan = coveringPlan(now()->addYear()->startOfYear(), now()->addYear()->endOfYear());
    budgetItem($newPlan, '9999', 'Anderes'); // no matching titel_nr

    $source = Project::factory()->by(user())->withState('terminated')->create(['name' => 'Old Project']);
    $source->posts()->create([
        'name' => 'Stuff', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(0), 'ausgaben' => Money::EUR(10000), 'titel_id' => $oldItem->id,
    ]);

    $component = Livewire::test('pages::project.edit-project', ['sourceId' => $source->id, 'sourceKind' => 'leftovers'])
        ->assertSet('budget_plan_id', $newPlan->id)
        ->assertCount('posts', 1);

    expect($component->get('posts')[0]['titel_id'])->toBeNull();
});

it('skips fully spent posts when creating from leftovers', function (): void {
    $oldItem = budgetItem($this->budgetPlan, '8000', 'Mixed');
    $newPlan = coveringPlan(now()->addYear()->startOfYear(), now()->addYear()->endOfYear());
    budgetItem($newPlan, '8000', 'Mixed');

    $source = Project::factory()->by(user())->withState('terminated')->create(['name' => 'Old Project']);
    $spent = $source->posts()->create([
        'name' => 'Spent', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(0), 'ausgaben' => Money::EUR(5000), 'titel_id' => $oldItem->id,
    ]);
    spendOnPost($spent->id, 50);
    $source->posts()->create([
        'name' => 'Remaining', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(0), 'ausgaben' => Money::EUR(10000), 'titel_id' => $oldItem->id,
    ]);

    Livewire::test('pages::project.edit-project', ['sourceId' => $source->id, 'sourceKind' => 'leftovers'])
        ->assertCount('posts', 1)
        ->assertSet('posts.0.name', 'Remaining');
});

it('remaps post titel when the budget plan is changed', function (): void {
    $matchedOld = budgetItem($this->budgetPlan, '5500', 'Matched');
    $unmatchedOld = budgetItem($this->budgetPlan, '5600', 'Unmatched');
    $newPlan = coveringPlan(now()->addYear()->startOfYear(), now()->addYear()->endOfYear());
    $matchedNew = budgetItem($newPlan, '5500', 'Matched'); // only this titel_nr exists in the new plan

    $project = Project::factory()->by(user())->create(['name' => 'Switch Plan']);
    $project->posts()->create([
        'name' => 'P1', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(0), 'ausgaben' => Money::EUR(10000), 'titel_id' => $matchedOld->id,
    ]);
    $project->posts()->create([
        'name' => 'P2', 'bemerkung' => 'This is a description that is long enough.',
        'einnahmen' => Money::EUR(0), 'ausgaben' => Money::EUR(10000), 'titel_id' => $unmatchedOld->id,
    ]);

    $component = Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->set('budget_plan_id', $newPlan->id);

    $posts = $component->get('posts');
    expect($posts[0]['titel_id'])->toBe($matchedNew->id)
        ->and($posts[1]['titel_id'])->toBeNull();
});

/** The edit form of $project, filled so that it passes the Applied ('wip') validation rules. */
function submittableProjectForm(Project $project)
{
    return Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->set('responsible', 'test@open-administration.de')
        ->call('addEmptyPost')
        ->set('posts.0.name', 'First Post')
        ->set('posts.0.ausgaben', Money::EUR(10000));
}

it('lets the owner submit their own draft', function (): void {
    $project = Project::factory()->by(user())->create(['org' => 'Other Committee']);

    submittableProjectForm($project)
        ->call('saveAs', 'wip')
        ->assertHasNoErrors();

    expect($project->refresh()->state->getValue())->toBe('wip');
});

it('refuses to submit somebody else\'s draft without transition permission', function (): void {
    $project = Project::factory()->by(cashOfficer())->create(['org' => 'Other Committee']);

    submittableProjectForm($project)
        ->call('saveAs', 'wip')
        ->assertHasErrors(['save']);

    expect($project->refresh()->state->getValue())->toBe('draft');
});

it('refuses a state change on save that only a budget officer may make', function (): void {
    $this->actingAs(cashOfficer());
    $project = Project::factory()->by(user())->withState('wip')->create();

    submittableProjectForm($project)
        ->call('saveAs', 'done-hv')
        ->assertHasErrors(['save']);

    expect($project->refresh()->state->getValue())->toBe('wip');
});

it('locks the copy source and carried attachments against client-side tampering', function (string $property, mixed $value): void {
    Livewire::test('pages::project.edit-project')->set($property, $value);
})->with([
    'sourceId' => ['sourceId', 1],
    'sourceKind' => ['sourceKind', 'copy'],
    'carryAttachmentIds' => ['carryAttachmentIds', [1]],
    'project_id' => ['project_id', 1],
])->throws(CannotUpdateLockedPropertyException::class);

/**
 * Regression guard for the "attachment cannot be deleted" bug (live in v4.4.0-v4.4.3).
 *
 * The delete loop in saveAs() called `ProjectAttachment::where(...)->findOrFail()`
 * with no argument, but findOrFail()'s id parameter is required -- so every removal
 * threw an ArgumentCountError. Because that extends Error rather than Exception, the
 * catch in saveAs() never caught it: the request 500'd and, since the loop runs inside
 * the open transaction, the *entire* save rolled back and the user lost their edits.
 *
 * So this asserts three things at once: the row goes, the file goes, and the unrelated
 * edits made in the same save survive.
 */
it('deletes an attachment and keeps the rest of the save', function (): void {
    Storage::fake('local');

    $project = Project::factory()->by(user())->create([
        'name' => 'Attachment Project',
        // Must resolve under the `email:rfc,dns` rule on save.
        'responsible' => 'test@open-administration.de',
    ]);
    $project->posts()->create([
        'name' => 'Existing Post',
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(5000),
        'bemerkung' => 'This is a description that is long enough for validation.',
    ]);

    $doomedPath = 'projects/'.$project->id.'/doomed.pdf';
    $keptPath = 'projects/'.$project->id.'/kept.pdf';
    Storage::put($doomedPath, '%PDF-doomed');
    Storage::put($keptPath, '%PDF-kept');
    $doomed = $project->attachments()->create([
        'path' => $doomedPath, 'name' => 'doomed.pdf', 'mime_type' => 'application/pdf', 'size' => 11,
    ]);
    $kept = $project->attachments()->create([
        'path' => $keptPath, 'name' => 'kept.pdf', 'mime_type' => 'application/pdf', 'size' => 9,
    ]);

    Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->assertCount('existingAttachments', 2)
        // Stored attachments carry all three affordances: preview on click,
        // download, and the remove button whose save path is the subject below.
        ->assertSeeHtml("kind: 'pdf'")
        ->assertSeeHtml(route('project.attachment.download', [$doomed->id, $doomed->name]))
        ->call('removeExistingAttachment', $doomed->id)
        // staged only -- nothing is touched until the save goes through
        ->assertCount('existingAttachments', 1)
        ->tap(fn () => expect(ProjectAttachment::find($doomed->id))->not->toBeNull())
        ->set('name', 'Attachment Project Renamed')
        ->call('saveAs', 'draft')
        ->assertHasNoErrors();

    expect(ProjectAttachment::find($doomed->id))->toBeNull()
        ->and(ProjectAttachment::find($kept->id))->not->toBeNull();
    Storage::assertMissing($doomedPath);
    Storage::assertExists($keptPath);

    // The transaction committed: the edits made alongside the removal are persisted.
    expect($project->refresh()->name)->toBe('Attachment Project Renamed')
        ->and($project->attachments)->toHaveCount(1);
});

/**
 * The delete is scoped by `projekt_id` as well as `id`, so a tampered
 * `deletedAttachmentIds` payload cannot reach another project's attachment.
 * firstOrFail() must still fail the save rather than silently skipping it.
 */
it('refuses to delete an attachment belonging to another project', function (): void {
    Storage::fake('local');

    $project = Project::factory()->by(user())->create([
        'name' => 'Owner Project',
        'responsible' => 'test@open-administration.de',
    ]);
    // A valid post, so the save passes validation and actually reaches the
    // delete loop -- otherwise this test would pass on a validation error
    // without ever exercising the scoping.
    $project->posts()->create([
        'name' => 'Existing Post',
        'einnahmen' => Money::EUR(0),
        'ausgaben' => Money::EUR(5000),
        'bemerkung' => 'This is a description that is long enough for validation.',
    ]);
    $other = Project::factory()->by(user())->create([
        'name' => 'Other Project',
        'responsible' => 'test@open-administration.de',
    ]);
    $foreignPath = 'projects/'.$other->id.'/foreign.pdf';
    Storage::put($foreignPath, '%PDF-foreign');
    $foreign = $other->attachments()->create([
        'path' => $foreignPath, 'name' => 'foreign.pdf', 'mime_type' => 'application/pdf', 'size' => 12,
    ]);

    Livewire::test('pages::project.edit-project', ['project_id' => $project->id])
        ->set('deletedAttachmentIds', [$foreign->id])
        ->call('saveAs', 'draft')
        // ModelNotFoundException from firstOrFail(), surfaced as a save error
        // rather than a 500, and the whole save rolled back with it.
        ->assertHasErrors('save');

    expect(ProjectAttachment::find($foreign->id))->not->toBeNull()
        ->and($project->refresh()->name)->toBe('Owner Project');
    Storage::assertExists($foreignPath);
});

it('cleans the description before saving it (OP#668)', function (): void {
    Livewire::test('pages::project.edit-project')
        ->set('name', 'Sanitized Project')
        ->set('responsible', 'test@open-administration.de')
        ->set('org', 'Test Org')
        ->set('beschreibung', '<p onclick="alert(1)" style="position: fixed">Beschreibung mit <a href="javascript:alert(1)">Link</a></p><script>alert(1)</script>')
        ->set('dateRange', ['start' => now()->format('Y-m-d'), 'end' => now()->addDays(5)->format('Y-m-d')])
        ->set('budget_plan_id', $this->budgetPlan->id)
        ->set('posts.0.name', 'First Post')
        ->set('posts.0.einnahmen', Money::EUR(0))
        ->set('posts.0.ausgaben', Money::EUR(10000))
        ->call('saveAs', 'draft')
        ->assertHasNoErrors();

    expect(Project::where('name', 'Sanitized Project')->latest('id')->first()->beschreibung)
        ->toBe('<p>Beschreibung mit <a>Link</a></p>');
});
