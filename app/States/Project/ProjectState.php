<?php

namespace App\States\Project;

use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\LegalBasis;
use App\Models\Project;
use App\Models\User;
use App\Rules\DescriptionLengthRule;
use App\Rules\ExactlyOneZeroMoneyRule;
use App\Rules\FluxEditorRule;
use App\Rules\NonNegativeMoneyRule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Livewire\Wireable;
use Spatie\ModelStates\Exceptions\InvalidConfig;
use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

abstract class ProjectState extends State implements Wireable
{
    public static string $name;

    public function iconName(): string
    {
        return 'file-pen';
    }

    public function color(): string
    {
        return 'bg-indigo-500';
    }

    public function label(): string
    {
        return __('project.stateNames.'.static::$name);
    }

    public function actionLabel(): string
    {
        return __('project.stateActions.'.static::$name);
    }

    public function expensable(): bool
    {
        return false;
    }

    /**
     * @throws InvalidConfig
     */
    #[\Override]
    public static function config(): StateConfig
    {
        $config = parent::config()
            ->default(Draft::class)
            ->allowTransition(Draft::class, Applied::class)
            ->allowTransition([ApprovedByOrg::class, ApprovedByFinance::class, ApprovedByOther::class], Terminated::class)
            ->allowTransition([Applied::class, NeedOrgApproval::class, NeedFinanceApproval::class], Revoked::class)
            ->allowTransition([Applied::class, Revoked::class], Draft::class);

        // here would be some dynamic logic from config possible

        $config = $config->allowTransition([
            Applied::class,
            NeedFinanceApproval::class,
            ApprovedByFinance::class,
            // NeedOrgApproval::class,
            ApprovedByOrg::class,
            ApprovedByOther::class,
            Terminated::class,
        ], NeedOrgApproval::class);

        $config = $config->allowTransition([
            Applied::class,
            NeedFinanceApproval::class,
            ApprovedByFinance::class,
            NeedOrgApproval::class,
            // ApprovedByOrg::class,
            ApprovedByOther::class,
            Terminated::class,
        ], ApprovedByOrg::class);

        $config = $config->allowTransition([
            Applied::class,
            // NeedFinanceApproval::class,
            ApprovedByFinance::class,
            NeedOrgApproval::class,
            ApprovedByOrg::class,
            ApprovedByOther::class,
            Terminated::class,
        ], NeedFinanceApproval::class);

        $config = $config->allowTransition([
            Applied::class,
            NeedFinanceApproval::class,
            // ApprovedByFinance::class,
            NeedOrgApproval::class,
            ApprovedByOrg::class,
            ApprovedByOther::class,
            Terminated::class,
        ], ApprovedByFinance::class);

        $config = $config->allowTransition([
            Applied::class,
            NeedFinanceApproval::class,
            ApprovedByFinance::class,
            NeedOrgApproval::class,
            ApprovedByOrg::class,
            // ApprovedByOther::class,
            Terminated::class,
        ], ApprovedByOther::class);

        return $config;
    }

    /**
     * @return array<string, mixed>
     */
    public function basicRules(): array
    {
        return [
            'name' => 'required|string|max:128',
            'responsible' => 'required|string|max:128|email',
            'org' => 'required|string|max:64',
            'protokoll' => 'sometimes|nullable|string|url',
            // OP#589: only a plan the picker offers — never an amendment or a newly picked Declined plan
            'budget_plan_id' => ['required', 'integer', Rule::in(BudgetPlan::assignableToProjects($this->getModel()->budget_plan_id)->pluck('id'))],
            'date_start' => 'required|date',
            'date_end' => 'required|date|after_or_equal:date_start',
            'beschreibung' => ['required', 'string', new FluxEditorRule, new DescriptionLengthRule],
            'posts' => 'required|array|min:1',
            'posts.*.id' => 'sometimes|integer',
            'posts.*.name' => 'required|string|max:128|min:1',
            'posts.*.einnahmen' => ['required', 'money:EUR', new NonNegativeMoneyRule],
            'posts.*.ausgaben' => ['required', 'money:EUR', new NonNegativeMoneyRule, new ExactlyOneZeroMoneyRule('posts.*.einnahmen')],
            'posts.*.position' => 'sometimes|integer',
            'posts.*.bemerkung' => 'sometimes|string|max:256',
        ];
    }

    public function budgetRules(): array
    {
        return [
            // Required, not `sometimes`: an unassigned title arrives as null, which `sometimes`
            // still hands to `integer` and reports as "muss eine ganze Zahl sein". Only Draft
            // tolerates a missing title (see Draft::budgetRules()).
            'posts.*.titel_id' => ['required', 'integer', $this->budgetItemExistsRule()],
        ];
    }

    /**
     * Existence rule for a post's titel_id: it must point at a bookable budget leaf (not a group
     * or mount). Mirrors BudgetItem::scopeBookable() — the validator query is a base query builder,
     * so the Eloquent scope can't be applied here and the predicate is repeated inline.
     */
    protected function budgetItemExistsRule(): Exists
    {
        return Rule::exists(BudgetItem::class, 'id')
            ->where('is_group', false)
            ->whereNull('referenced_plan_id');
    }

    /**
     * @return array<string, Exists[]|string[]|string>
     */
    public function approvalRules(): array
    {
        return [
            'recht' => ['sometimes', 'nullable', 'string', Rule::exists(LegalBasis::class, 'slug')],
            'recht_additional' => 'sometimes|nullable|string|max:512',
        ];
    }

    public function rules(): array
    {
        // merge all rules
        return $this->basicRules() + $this->budgetRules() + $this->approvalRules();
    }

    public function approvalFields(): array
    {
        return array_values($this->approvalRules());
    }

    public function budgetFields(): array
    {
        return array_keys($this->budgetRules());
    }

    public function basicFields(): array
    {
        return array_keys($this->basicRules());
    }

    public function fields(): array
    {
        return array_keys($this->rules());
    }

    /**
     * Create and return a validator instance for the provided data or the model's attributes.
     *
     * If the provided data is empty, it retrieves the model's attributes and populates additional
     * data such as related posts and attachments.
     *
     * @param  array<string, mixed>  $data  An optional array of data to validate. If empty, the model's attributes will be used.
     * @return \Illuminate\Contracts\Validation\Validator The validator instance for the given data.
     */
    public function getValidator(array $data = [], ?User $user = null): \Illuminate\Contracts\Validation\Validator
    {
        if ($data === []) {
            $model = $this->getModel();
            $data = $this->getModel()->getAttributes();
            $data['posts'] = $model->posts->all();
        }

        return Validator::make($data, static::rules());
    }

    public function validate(array $data = []): array
    {
        return $this->getValidator($data)->validate();
    }

    public function toLivewire(): array
    {
        return [$this->getValue(), $this->getModel()->getKey()];
    }

    public static function fromLivewire($value)
    {
        [$name, $id] = $value;
        $model = Project::find($id);

        return ProjectState::make($name, $model);
    }
}
