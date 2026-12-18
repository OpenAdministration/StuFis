<div class="space-y-10">
    <div>
        <flux:heading size="lg">{{ __('budget-plan.edit.headline') }}</flux:heading>
        <flux:text class="mt-2">{{ __('budget-plan.edit.sub') }}</flux:text>
    </div>

    {{-- past Resolved only the Saldo tab's options can change (OP#652) — the rest stays visible, greyed out --}}
    @unless($editable)
        <flux:callout variant="secondary" icon="lock-closed" class="max-w-3xl" :text="__('budget-plan.edit.options-only', ['state' => $state_label])"/>
    @endunless
    <flux:fieldset class="max-w-3xl" :disabled="! $editable">
        <div class="grid grid-cols-2 gap-x-16 gap-y-6">
            <flux:input wire:model.live.blur="organization" :label="__('budget-plan.edit.organization')" type="text" :description="__('budget-plan.edit.organization-sub')"/>
            <flux:select
                variant="listbox"
                wire:model.live="fiscal_year_id"
                :label="__('budget-plan.fiscal-year')"
                :description="__('budget-plan.edit.fiscal-year-sub')"
                :placeholder="__('budget-plan.edit.no-fiscal-year')"
                clearable
            >
                @foreach($fiscal_years as $fiscal_year)
                    <flux:select.option wire:key="fiscal-{{$fiscal_year->id}}" value="{{$fiscal_year->id}}">{{ $fiscal_year->start_date->format('d.m.y') }} - {{ $fiscal_year->end_date->format('d.m.y') }}</flux:select.option>
                @endforeach

                {{-- pinned create action at the bottom of the dropdown --}}
                <flux:select.option.create wire:click="createFiscalYear">{{ __('budget-plan.edit.add-fiscal-year') }}</flux:select.option.create>
            </flux:select>
        </div>
    </flux:fieldset>
    <flux:tab.group class="max-w-7xl">
        <flux:tabs wire:model.live="tab">
            <flux:tab name="in" :disabled="! $editable">
                {{ __('budget-plan.edit.tab-headline.in') }}
                <flux:badge color="indigo" size="sm"><span wire:text="totals.in">{{ $in_total->format() }}</span></flux:badge>
            </flux:tab>
            <flux:tab name="out" :disabled="! $editable">
                {{ __('budget-plan.edit.tab-headline.out') }}
                <flux:badge color="indigo" size="sm"><span wire:text="totals.out">{{ $out_total->format() }}</span></flux:badge>
            </flux:tab>
            <flux:tab name="balance">
                {{ __('budget-plan.edit.tab-headline.balance') }}
                {{-- the badges follow $totals, which a typed-in value updates without a re-render; one
                     per sign, since the colour is a server-side prop --}}
                <flux:badge color="red" size="sm" data-planned-result wire:show="totals.negative" :style="$planned_result->isNegative() ? null : 'display: none'">
                    <span wire:text="totals.result">{{ $planned_result_text }}</span>
                </flux:badge>
                <flux:badge color="green" size="sm" data-planned-result wire:show="! totals.negative" :style="$planned_result->isNegative() ? 'display: none' : null">
                    <span wire:text="totals.result">{{ $planned_result_text }}</span>
                </flux:badge>
            </flux:tab>
        </flux:tabs>
        {{-- a frozen plan's titles aren't rendered at all: their tabs can't be opened --}}
        @foreach($editable ? \App\Models\Enums\BudgetType::cases() : [] as $budgetType)
            <flux:tab.panel :name="$budgetType->slug()">
                {{-- only the open side is rendered: every structural change re-renders the editor, and the
                     hidden side doubled that work (typed-in names and values skip the render, see
                     updatedItems). Switching tabs round-trips anyway (wire:model.live), so the panel
                     shows a spinner until its titles arrive. --}}
                @if($tab !== $budgetType->slug())
                    <div class="flex justify-center py-10" data-tab-loading>
                        <flux:icon.loading class="text-zinc-400"/>
                    </div>
                @else
                <flux:fieldset class="min-w-0">
                    {{-- first track shrinks to the drag-handle width; tracks 2-8 stay equal so all col-start/col-span/subgrid references below are unchanged --}}
                    {{-- OP#642: below ~48rem the editor scrolls sideways instead of squeezing its inputs (the
                         fieldset needs min-w-0: browsers size a <fieldset> to its min-content, so it would grow
                         to the grid and push the whole page wide instead); the
                         row menus and tooltips are native popovers, so the scroll box does not clip them --}}
                    <div class="overflow-x-auto">
                        <div class="grid grid-cols-[auto_repeat(7,minmax(0,1fr))] min-w-3xl px-4">
                            <div class="col-span-8 grid grid-cols-subgrid gap-4">
                                <div class="col-start-2 flex items-center gap-2">
                                    {{ __('budget-plan.budget-shortname') }}
                                    <flux:tooltip toggleable>
                                        <flux:button icon="information-circle" size="sm" variant="subtle" />
                                        <flux:tooltip.content class="max-w-[20rem] space-y-2">
                                            {{ __('budget-plan.edit.table.headline.shortname-hint') }}
                                        </flux:tooltip.content>
                                    </flux:tooltip>
                                </div>
                                <div class="col-start-4 flex items-center gap-2">
                                    {{ __('budget-plan.budget-longname') }}
                                    <flux:tooltip toggleable>
                                        <flux:button icon="information-circle" size="sm" variant="subtle" />
                                        <flux:tooltip.content class="max-w-[20rem] space-y-2">
                                            {{ __('budget-plan.edit.table.headline.name-hint') }}
                                        </flux:tooltip.content>
                                    </flux:tooltip>
                                </div>
                                <div class="col-start-6 col-span-2 flex justify-end items-center gap-2">
                                    {{ __('budget-plan.budget-value') }}
                                    <flux:tooltip toggleable>
                                        <flux:button icon="information-circle" size="sm" variant="subtle"/>
                                        <flux:tooltip.content class="max-w-[20rem] space-y-2">
                                            {{ __('budget-plan.edit.table.headline.value-hint') }}
                                        </flux:tooltip.content>
                                    </flux:tooltip>
                                </div>
                            </div>
                            <div class="col-span-8 grid grid-cols-subgrid gap-x-4"
                                 wire:sort="sort">
                                @foreach($root_items[$budgetType->slug()] as $item)
                                    <x-budgetplan.item-group-edit :item="$item" :values="$values" :category="$budgetType->slug()"
                                                                  :tax-budget-ids="$tax_budget_ids"/>
                                @endforeach
                            </div>
                            <div class="col-start-1 col-span-4 grid grid-cols-subgrid gap-4">
                                {{-- span all 4 sub-columns so the button text doesn't force the auto col-1 (handle) track wider --}}
                                <div class="col-span-4 flex gap-2 justify-self-start">
                                    <flux:button icon="plus" wire:click="addGroup({{ $budgetType->value }})" variant="subtle">{{ __('budget-plan.edit.new-group') }}</flux:button>
                                    <flux:button icon="plus" wire:click="addRootBudget({{ $budgetType->value }})" variant="subtle">{{ __('budget-plan.edit.new-budget') }}</flux:button>
                                    {{-- on both sides; the titles are expenses, so the action switches to that tab (OP#673) --}}
                                    @if(\App\Models\Setting::get('tax.active', false))
                                        <flux:button icon="receipt-percent" wire:click="addTaxBudgets" variant="subtle">{{ __('budget-plan.edit.add-tax-budgets') }}</flux:button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </flux:fieldset>
                @endif
            </flux:tab.panel>
        @endforeach
        {{-- OP#652: the estimated Anfangsbestand and the accounts whose real balance replaces it once the fiscal year has begun --}}
        <flux:tab.panel name="balance">
            <div class="flex flex-col gap-10">
                {{-- the planned result first, as an equation across the full width; the inputs below explain it --}}
                <div class="space-y-3">
                    <div class="grid grid-cols-1 items-stretch gap-3 tabular-nums md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)_auto_minmax(0,1fr)_auto_minmax(0,1fr)]" data-planned-result-strip>
                        <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                            <div class="flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400">
                                {{ __('budget-plan.edit.opening-balance.row') }}
                                <flux:badge size="sm">{{ __('budget-plan.opening-balance.estimated') }}</flux:badge>
                            </div>
                            <div class="mt-1 text-xl font-semibold whitespace-nowrap">{{ $estimate->format() }}</div>
                        </div>
                        <div class="self-center text-center text-xl text-zinc-400" aria-hidden="true">+</div>
                        <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                            <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('budget-plan.edit.tab-headline.in') }}</div>
                            <div class="mt-1 text-xl font-semibold whitespace-nowrap">{{ $in_total->format() }}</div>
                        </div>
                        <div class="self-center text-center text-xl text-zinc-400" aria-hidden="true">−</div>
                        <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                            <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('budget-plan.edit.tab-headline.out') }}</div>
                            <div class="mt-1 text-xl font-semibold whitespace-nowrap">{{ $out_total->format() }}</div>
                        </div>
                        <div class="self-center text-center text-xl text-zinc-400" aria-hidden="true">=</div>
                        <div @class([
                            'rounded-lg border p-4',
                            'border-red-200 bg-red-50 dark:border-red-900 dark:bg-red-950/40' => $planned_result->isNegative(),
                            'border-green-200 bg-green-50 dark:border-green-900 dark:bg-green-950/40' => ! $planned_result->isNegative(),
                        ])>
                            <div class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('budget-plan.edit.opening-balance.result-heading') }}</div>
                            <div @class([
                                'mt-1 text-xl font-semibold whitespace-nowrap',
                                'text-red-700 dark:text-red-400' => $planned_result->isNegative(),
                                'text-green-700 dark:text-green-400' => ! $planned_result->isNegative(),
                            ])>{{ $planned_result_text }}</div>
                        </div>
                    </div>
                    <flux:text size="sm">{{ __('budget-plan.edit.opening-balance.result-hint') }}</flux:text>
                </div>

                {{-- the estimate and the accounts below it share one width, so their edges line up --}}
                <div class="flex max-w-2xl flex-col gap-8">
                    {{-- label and description take the full width; the amount itself needs far less --}}
                    <flux:field>
                        <flux:label for="estimated-opening-balance">{{ __('budget-plan.edit.opening-balance.estimate') }}</flux:label>
                        <flux:description>{{ __('budget-plan.edit.opening-balance.estimate-sub') }}</flux:description>
                        <div class="max-w-48">
                            <x-money-input id="estimated-opening-balance" wire:model.live.blur="estimated_opening_balance"
                                           :placeholder="__('budget-plan.edit.opening-balance.estimate-placeholder')"/>
                        </div>
                    </flux:field>

                    <flux:checkbox.group wire:model.live="bank_account_ids" variant="cards" class="flex-col"
                                         :label="__('budget-plan.edit.opening-balance.accounts')"
                                         :description="$has_fiscal_year ? __('budget-plan.edit.opening-balance.accounts-sub', ['date' => $fiscal_year_start?->format('d.m.y')]) : null"
                                         :disabled="! $has_fiscal_year">
                        @unless($has_fiscal_year)
                            <flux:callout variant="warning" icon="exclamation-triangle" :text="__('budget-plan.edit.opening-balance.no-fiscal-year')"/>
                        @endunless
                        @foreach($bank_accounts as $row)
                            <flux:checkbox wire:key="account-{{ $row['account']->id }}" :value="$row['account']->id">
                                <flux:checkbox.indicator/>
                                <flux:icon :name="$row['account']->manually_enterable ? 'banknotes' : 'credit-card'" variant="outline" class="size-5 text-zinc-500"/>
                                <div class="min-w-0 flex-1">
                                    <flux:heading class="leading-4">{{ $row['account']->name }}</flux:heading>
                                    <flux:text size="sm" class="mt-1">{{ $row['account']->manually_enterable ? __('budget-plan.edit.opening-balance.cash') : $row['account']->formattedIban() }}</flux:text>
                                </div>
                                {{-- two lines like the name/IBAN beside it; fixed width, so the amounts line up under each other and under the sum --}}
                                <div class="w-28 shrink-0 text-right tabular-nums">
                                    <flux:heading class="leading-4">{{ $row['balance']?->format() ?? '–' }}</flux:heading>
                                    <flux:text size="sm" class="mt-1">{{ $reference_date?->format('d.m.y') ?? __('budget-plan.edit.opening-balance.today') }}</flux:text>
                                </div>
                            </flux:checkbox>
                        @endforeach
                        {{-- inside the group, so it keeps the cards' gap; px-4 matches the card padding --}}
                        @if($has_fiscal_year)
                            <div class="flex items-center justify-between gap-4 border-t border-zinc-200 px-4 pt-3 text-sm tabular-nums dark:border-zinc-700" data-selected-balance>
                                <span class="text-zinc-600 dark:text-zinc-400">
                                    {{ $reference_date ? __('budget-plan.edit.opening-balance.selected-at', ['date' => $reference_date->format('d.m.y')]) : __('budget-plan.edit.opening-balance.selected-today') }}
                                    <span class="text-zinc-500">({{ __('budget-plan.edit.opening-balance.estimate-short') }}: {{ $estimate->format() }})</span>
                                </span>
                                <span class="w-28 shrink-0 text-right font-semibold">{{ $selected_balance->format() }}</span>
                            </div>
                        @endif
                    </flux:checkbox.group>
                </div>
            </div>
        </flux:tab.panel>
    </flux:tab.group>
    <div class="flex gap-2">
        @if($editable)
            <flux:button wire:click="save" variant="primary">{{ __('budget-plan.edit.save') }}</flux:button>
        @else
            {{-- the options save as they change; there is nothing left to submit --}}
            <flux:button :href="route('budget-plan.view', $plan_id)" wire:navigate variant="primary">{{ __('budget-plan.edit.back-to-plan') }}</flux:button>
        @endif
    </div>

    {{-- OP#638: deleting a group takes its whole subtree with it, so the confirmation names
         every doomed title instead of just counting them. Its own component, so opening it does
         not re-render the editor behind it — the row menus arm it by dispatching an event. --}}
    <livewire:budget-plan.delete-subtree-modal :plan-id="$plan_id"/>

    {{-- OP#637: re-parent an item with its subtree; armed by the row menus with move-item --}}
    <livewire:budget-plan.move-item-modal :plan-id="$plan_id"/>

    {{-- turn an item into a reference to another plan's in/out; armed with mount-plan --}}
    <livewire:budget-plan.mount-plan-modal :plan-id="$plan_id"/>

    {{-- the rows' "…" menu, rendered once for the whole tree; armed with row-menu --}}
    @if($editable)
        <livewire:budget-plan.row-menu :plan-id="$plan_id"/>
    @endif
</div>
