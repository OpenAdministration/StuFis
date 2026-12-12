<?php

use App\Models\LegalBasis;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Support\Budget\TaxBudgetAdder;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layout.app', ['size' => 'sm'])] class extends Component
{
    public string $mailDomain = '';

    public int $descMin = 50;

    public int $descMax = -1;

    public bool $protocolActive = false;

    public string $protocolLabel = '';

    /** Hard upper bound for receiptMaxSizeMb: the legacy UPLOAD_MAX_SIZE (~40 MB) FileHandler enforces. */
    public const RECEIPT_MAX_SIZE_MB_CAP = 40;

    /** Max size of one receipt (Beleg) in an Abrechnung, in MB (expense.receipt.max_size_mb). */
    public int $receiptMaxSizeMb = 12;

    public string $committeeMode = 'filter';

    /** Committee list, one entry per line (textarea-friendly view of user.committees.data). */
    public string $committeesData = '';

    public bool $taxActive = false;

    /**
     * Template rates (percent) the "Umsatzsteuer-Titel hinzufügen" action creates budgets for
     * (tax.rates, OP#673). Changing them never touches existing tax budgets.
     *
     * @var list<int|float>
     */
    public array $taxRates = [];

    /** The rate typed into the add field of the tax rate list. */
    public string $newTaxRate = '';

    /** Percent of Plan past which a title's Gebucht/Beschlossen is flagged yellow (budget.utilization.*). */
    public int $utilizationWarning = 100;

    /** Percent of Plan past which the flag turns red; must lie above the warning threshold. */
    public int $utilizationCritical = 150;

    /** Whether Ausgaben titles are graded against the thresholds (budget.utilization.expense). */
    public bool $utilizationExpense = true;

    /** Whether Einnahmen titles are graded against the thresholds (budget.utilization.income). */
    public bool $utilizationIncome = false;

    public bool $datev = false;

    /**
     * Editable rows of the legal_bases table (project legal grounds / Rechtsgrundlagen).
     * `_key` is a stable client-side id for wire:key / wire:sort (rows may be unsaved).
     *
     * @var list<array{_key:string, id:?int, slug:string, label:string, label_additional:?string, hint_text:?string, placeholder:?string, is_active:bool}>
     */
    public array $legalBases = [];

    public function mount(): void
    {
        $this->authorize('view-app-configuration', User::class);

        // Keys present in Setting::defaults() resolve their fallback there; passing a
        // default here would mask it. committees.mode/data have no default, so seed one.
        $this->mailDomain = (string) Setting::get('mail_domain');
        $this->descMin = (int) Setting::get('project.description.min_length');
        $this->descMax = (int) Setting::get('project.description.max_length');
        $this->protocolActive = (bool) Setting::get('project.protocol_url.active');
        $this->protocolLabel = (string) Setting::get('project.protocol_url.label');
        $this->receiptMaxSizeMb = (int) Setting::get('expense.receipt.max_size_mb');
        $this->committeeMode = (string) Setting::get('user.committees.mode', 'filter');
        $this->committeesData = implode("\n", Setting::get('user.committees.data', []) ?? []);
        $this->taxActive = (bool) Setting::get('tax.active');
        $this->taxRates = $this->storableRates(Setting::get('tax.rates') ?? []);
        $this->utilizationWarning = (int) Setting::get('budget.utilization.warning_percent');
        $this->utilizationCritical = (int) Setting::get('budget.utilization.critical_percent');
        $this->utilizationExpense = (bool) Setting::get('budget.utilization.expense');
        $this->utilizationIncome = (bool) Setting::get('budget.utilization.income');
        $this->datev = (bool) Setting::get('datev');

        $this->legalBases = LegalBasis::ordered()->get()
            ->map(fn (LegalBasis $basis): array => [
                '_key' => (string) Str::uuid(),
                'id' => $basis->id,
                'slug' => $basis->slug,
                'label' => $basis->label,
                'label_additional' => $basis->label_additional,
                'hint_text' => $basis->hint_text,
                'placeholder' => $basis->placeholder,
                'is_active' => $basis->is_active,
            ])
            ->all();
    }

    public function addTaxRate(): void
    {
        $this->validateOnly('newTaxRate', [
            'newTaxRate' => ['required', 'numeric', 'gt:0', 'lt:100', 'decimal:0,2', function (string $attribute, mixed $value, Closure $fail): void {
                if (in_array(round((float) $value, 2), array_map(floatval(...), $this->taxRates), true)) {
                    $fail(__('settings.tax-rates.duplicate'));
                }
            }],
        ]);

        $this->taxRates = $this->storableRates([...$this->taxRates, $this->newTaxRate]);
        $this->newTaxRate = '';
    }

    /** The last rate stays: the tax action needs at least one (OP#673). */
    public function removeTaxRate(int $index): void
    {
        if (count($this->taxRates) <= 1) {
            return;
        }

        unset($this->taxRates[$index]);
        $this->taxRates = array_values($this->taxRates);
    }

    /**
     * Clean, sorted rates; whole numbers as int, so the stored JSON reads [7, 19], not [7.0, 19.0].
     *
     * @param  iterable<int|float|string>  $rates
     * @return list<int|float>
     */
    private function storableRates(iterable $rates): array
    {
        return TaxBudgetAdder::normalizeRates($rates)
            ->map(fn (float $rate): int|float => floor($rate) === $rate ? (int) $rate : $rate)
            ->all();
    }

    public function addLegalBasis(): void
    {
        $this->legalBases[] = [
            '_key' => (string) Str::uuid(),
            'id' => null,
            'slug' => '',
            'label' => '',
            'label_additional' => null,
            'hint_text' => null,
            'placeholder' => null,
            'is_active' => true,
        ];
    }

    /** Reorder rows when one is dragged to a new position; persisted as sort_order on save. */
    public function sortLegalBases(string $key, int $position): void
    {
        $rows = $this->legalBases;
        $from = collect($rows)->search(fn (array $row): bool => $row['_key'] === $key);

        if ($from === false) {
            return;
        }

        $moved = $rows[$from];
        unset($rows[$from]);
        $rows = array_values($rows);
        array_splice($rows, $position, 0, [$moved]);

        $this->legalBases = $rows;
    }

    /**
     * Drop a legal basis row. A stored basis still referenced by a project is kept
     * (its slug lives on those projects) — the admin should deactivate it instead.
     */
    public function removeLegalBasis(int $index): void
    {
        $row = $this->legalBases[$index] ?? null;

        if ($row === null) {
            return;
        }

        if ($row['id'] !== null && Project::where('recht', $row['slug'])->exists()) {
            Flux::toast(__('settings.legal-bases.in-use'), variant: 'warning');

            return;
        }

        unset($this->legalBases[$index]);
        $this->legalBases = array_values($this->legalBases);
    }

    /**
     * @return array<string, array<mixed[], mixed>>
     */
    protected function rules(): array
    {
        return [
            'mailDomain' => ['required', 'string'],
            'descMin' => ['required', 'integer', 'min:0'],
            // -1 disables the upper bound; any other value must be >= the minimum.
            'descMax' => ['required', 'integer', 'min:-1', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== -1 && $value < $this->descMin) {
                    $fail(__('settings.description-max.invalid'));
                }
            }],
            'protocolActive' => ['boolean'],
            'protocolLabel' => ['nullable', 'string'],
            'receiptMaxSizeMb' => ['required', 'integer', 'min:1', 'max:'.self::RECEIPT_MAX_SIZE_MB_CAP],
            'committeeMode' => ['required', Rule::in(['filter', 'all', 'raw'])],
            'committeesData' => ['nullable', 'string'],
            'taxActive' => ['boolean'],
            // OP#673: the tax action needs a rate to create anything; only enforced while it is on,
            // since the list is hidden otherwise
            'taxRates' => ['array', Rule::requiredIf($this->taxActive)],
            'taxRates.*' => ['numeric', 'gt:0', 'lt:100'],
            // 100 <= warning < critical: a warning below the plan would flag titles still within it
            'utilizationWarning' => ['required', 'integer', 'min:100'],
            'utilizationCritical' => ['required', 'integer', 'gt:utilizationWarning'],
            'utilizationExpense' => ['boolean'],
            'utilizationIncome' => ['boolean'],
            'datev' => ['boolean'],
            'legalBases' => ['array'],
            'legalBases.*.slug' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/', 'distinct:ignore_case'],
            'legalBases.*.label' => ['required', 'string', 'max:255'],
            'legalBases.*.label_additional' => ['nullable', 'string', 'max:255'],
            'legalBases.*.hint_text' => ['nullable', 'string', 'max:1000'],
            'legalBases.*.placeholder' => ['nullable', 'string', 'max:255'],
            'legalBases.*.is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed[]|string>
     */
    protected function messages(): array
    {
        return [
            'taxRates.required' => __('settings.tax-rates.required'),
            'utilizationWarning.min' => __('settings.utilization-warning.invalid'),
            'utilizationCritical.gt' => __('settings.utilization-critical.invalid'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'newTaxRate' => __('settings.tax-rates.attribute'),
            'taxRates.*' => __('settings.tax-rates.attribute'),
        ];
    }

    public function save(): void
    {
        $this->authorize('update-app-configuration', User::class);

        $this->validate();

        Setting::set('mail_domain', $this->mailDomain);
        Setting::set('project.description.min_length', $this->descMin);
        Setting::set('project.description.max_length', $this->descMax);
        Setting::set('project.protocol_url.active', $this->protocolActive);
        Setting::set('project.protocol_url.label', $this->protocolLabel);
        Setting::set('expense.receipt.max_size_mb', $this->receiptMaxSizeMb);
        Setting::set('user.committees.mode', $this->committeeMode);
        Setting::set('user.committees.data', $this->committeeList());
        Setting::set('tax.active', $this->taxActive);
        Setting::set('tax.rates', $this->storableRates($this->taxRates));
        Setting::set('budget.utilization.warning_percent', $this->utilizationWarning);
        Setting::set('budget.utilization.critical_percent', $this->utilizationCritical);
        Setting::set('budget.utilization.expense', $this->utilizationExpense);
        Setting::set('budget.utilization.income', $this->utilizationIncome);
        Setting::set('datev', $this->datev);

        $this->syncLegalBases();

        Flux::toast(__('settings.saved'), variant: 'success');
    }

    /**
     * Upsert the edited legal bases (sort_order follows row order) and delete the rows
     * the admin removed — but never one still referenced by a project, to keep those
     * projects' legal-ground lookups intact.
     */
    private function syncLegalBases(): void
    {
        $keptIds = [];

        foreach ($this->legalBases as $index => $row) {
            $basis = LegalBasis::updateOrCreate(
                ['slug' => $row['slug']],
                [
                    'label' => $row['label'],
                    'label_additional' => $row['label_additional'] ?: null,
                    'hint_text' => $row['hint_text'] ?: null,
                    'placeholder' => $row['placeholder'] ?: null,
                    'sort_order' => $index,
                    'is_active' => (bool) $row['is_active'],
                ]
            );

            $keptIds[] = $basis->id;
        }

        LegalBasis::whereNotIn('id', $keptIds)
            ->get()
            ->each(function (LegalBasis $basis): void {
                if (! Project::where('recht', $basis->slug)->exists()) {
                    $basis->delete();
                }
            });
    }

    /**
     * The textarea content as a clean list: trimmed, blank lines dropped, re-indexed.
     *
     * @return list<string>
     */
    private function committeeList(): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $this->committeesData))
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->values()
            ->all();
    }
};
