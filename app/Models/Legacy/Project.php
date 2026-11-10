<?php

namespace App\Models\Legacy;

use App\Events\UpdatingModel;
use App\Models\BudgetPlan;
use App\Models\LegalBasis;
use App\Models\Setting;
use App\Models\User;
use App\States\Project\ProjectState;
use Carbon\Carbon;
use Cknow\Money\Money;
use Database\Factories\Legacy\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Support\Collection;
use Spatie\ModelStates\HasStates;

/**
 * App\Models\Legacy\Project
 *
 * @property int $id
 * @property int $creator_id
 * @property int|null $budget_plan_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int $version
 * @property ProjectState $state
 * @property int $stateCreator_id
 * @property string $name
 * @property string $org
 * @property string $org_mail
 * @property string $protokoll
 * @property string $recht
 * @property string $recht_additional
 * @property Carbon $date_start
 * @property Carbon $date_end
 * @property string $beschreibung
 * @property Collection<Expense> $expenses
 * @property User $user
 * @property-read Collection<ProjectPost> $posts
 * @property-read int|null $posts_count
 * @property-read User $creator
 * @property-read int|null $expenses_count
 * @property-read User $stateCreator
 *
 * @method static Builder|Project newModelQuery()
 * @method static Builder|Project newQuery()
 * @method static Builder|Project query()
 * @method static Builder|Project whereState($field, ProjectState|array<ProjectState> $states)
 * @method static Builder|Project whereNotState($field, ProjectState|array<ProjectState> $states)
 * @method static Builder|Project whereBeschreibung($value)
 * @method static Builder|Project whereCreatedAt($value)
 * @method static Builder|Project whereCreatorId($value)
 * @method static Builder|Project whereDateEnd($value)
 * @method static Builder|Project whereDateStart($value)
 * @method static Builder|Project whereId($value)
 * @method static Builder|Project whereUpdatedAt($value)
 * @method static Builder|Project whereName($value)
 * @method static Builder|Project whereOrg($value)
 * @method static Builder|Project whereOrgMail($value)
 * @method static Builder|Project whereProtokoll($value)
 * @method static Builder|Project whereRecht($value)
 * @method static Builder|Project whereRechtAdditional($value)
 * @method static Builder|Project whereResponsible($value)
 * @method static Builder|Project whereStateCreatorId($value)
 * @method static Builder|Project whereVersion($value)
 * @method static ProjectFactory factory($count = null, $state = [])
 * @method HasOneOrManyThrough throughPosts()
 *
 * @mixin \Eloquent
 *
 * @property string $responsible The responsible person's email (domain will be automatically appended if missing)
 */
#[Guarded(['id'])]
#[Table(name: 'projekte')]
class Project extends Model
{
    use HasFactory;
    use HasStates;

    protected function responsible(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $value === null || $value === '' || str_contains($value, '@') ? $value : $value.'@'.Setting::get('mail_domain'),
            set: fn (string $value): string => $value === '' || str_contains($value, '@') ? $value : $value.'@'.Setting::get('mail_domain'),
        );
    }

    public function legalBasis(): HasOne|Builder
    {
        return $this->hasOne(LegalBasis::class, 'slug', 'recht');
    }

    protected $dispatchesEvents = [
        'updating' => UpdatingModel::class,
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'state' => ProjectState::class,
            'budget_plan_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'date_start' => 'date',
            'date_end' => 'date',
        ];
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'projekt_id', 'id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function stateCreator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stateCreator_id');
    }

    /**
     * The project this one was created from (via "copy" or "leftovers").
     *
     * @return BelongsTo<Project, $this>
     */
    public function sourceProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'source_id');
    }

    /**
     * Projects created from this one (via "copy" or "leftovers").
     *
     * @return HasMany<Project, $this>
     */
    public function derivedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'source_id');
    }

    public function relatedBudgetPlan(): ?BudgetPlan
    {
        return BudgetPlan::find($this->budget_plan_id);
    }

    /**
     * Get the ordered posts associated with the project.
     *
     * @return HasMany<ProjectPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(ProjectPost::class, 'projekt_id')->orderBy('position');
    }

    public function expensePosts(): HasManyThrough
    {
        return $this->throughPosts()->hasExpensePosts();
    }

    /**
     * @return HasMany<ProjectAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectAttachment::class, 'projekt_id', 'id');
    }

    public function totalAusgaben(): Money
    {
        return $this->posts()->sumMoney('ausgaben');
    }

    public function totalUsedAusgaben(): Money
    {
        return $this->expensePosts()->sumMoney('beleg_posten.ausgaben');
    }

    public function totalRemainingAusgaben(): Money
    {
        return $this->posts()->sumMoney('ausgaben')->subtract($this->totalUsedAusgaben());
    }

    public function totalRatioAusgaben(): int
    {
        $out = $this->totalAusgaben();
        if ($out->isZero()) {
            return 0;
        }

        return (int) ($this->totalUsedAusgaben()->ratioOf($out) * 100);
    }

    public function totalEinnahmen(): Money
    {
        return $this->posts()->sumMoney('einnahmen');
    }

    public function totalUsedEinnahmen(): Money
    {
        return $this->expensePosts()->sumMoney('beleg_posten.einnahmen');
    }

    public function totalRemainingEinnahmen(): Money
    {
        return $this->posts()->sumMoney('einnahmen')->subtract($this->totalUsedEinnahmen());
    }

    public function totalRatioEinnahmen(): int
    {
        $in = $this->totalEinnahmen();
        if ($in->isZero()) {
            return 0;
        }

        return (int) ($this->totalUsedEinnahmen()->ratioOf($in) * 100);
    }
}
