@php use App\Models\Enums\BudgetItemChangeAction;use App\Models\Enums\BudgetType; @endphp

<div class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="lg">
                {{ __('budget-plan.amendment.edit-headline') }} · {{ $parentPlan->label() }} · {{ $amendment->label() }}
                <flux:badge color="zinc" size="sm">{{ __('budget-plan.amendment.badge') }}</flux:badge>
            </flux:heading>
            <flux:text class="mt-2">{{ __('budget-plan.amendment.edit-sub') }}</flux:text>
        </div>
        {{-- F4 (OP#581): explicit back affordance to the amendment's own view (mirrors edit-project's
             back button pattern) — the editor otherwise has no way back except the browser button --}}
        <flux:button :href="route('budget-plan.view', $amendment->id)" wire:navigate variant="outline"
                     icon="arrow-left">{{ __('budget-plan.amendment.back-to-view') }}</flux:button>
    </div>

    {{-- OP#586: two steps instead of tabs in tabs. Both stay reachable at any time — reasons are
         optional (OP#581), so nothing ever blocks moving on. --}}
    @php
        $changeCount = $changes->count();
        $changeCountText = trans_choice('budget-plan.amendment.step.change-count', $changeCount, ['count' => $changeCount]);
        // label, hint, and the hint's short form for compact screens (OP#642)
        $steps = [
            1 => [__('budget-plan.amendment.step.titles'), $changeCountText, $changeCountText],
            2 => [
                __('budget-plan.amendment.step.reasons'),
                __('budget-plan.amendment.step.reasons-progress', ['done' => $reasoned_count, 'total' => $changeCount]),
                __('budget-plan.amendment.step.reasons-progress-short', ['done' => $reasoned_count, 'total' => $changeCount]),
            ],
        ];
    @endphp
    <flux:card class="max-w-7xl p-3!">
        {{-- OP#642: on compact screens the connector line goes and the steps spread across the card;
             labels never wrap, the step-2 hint switches to its short form (full text as tooltip), and
             only that hint may still wrap as a last resort --}}
        <nav aria-label="{{ __('budget-plan.amendment.step.nav-label') }}" class="flex items-center gap-3 compact:justify-between compact:gap-1">
            @foreach($steps as $number => [$stepLabel, $stepHint, $stepHintShort])
                @if(! $loop->first)
                    <div @class(['h-0.5 min-w-8 flex-1 compact:hidden', 'bg-zinc-800' => $step > 1, 'bg-zinc-200' => $step === 1])></div>
                @endif
                <flux:button variant="ghost" wire:click="goToStep({{ $number }})" class="h-auto! min-w-0 py-2!"
                             :aria-current="$step === $number ? 'step' : null">
                    <span class="flex items-center gap-3 text-left">
                        <span @class([
                            'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                            'bg-zinc-800 text-white' => $step === $number,
                            'bg-green-600 text-white' => $step !== $number && $number < $step,
                            'border-2 border-zinc-300 text-zinc-600' => $number > $step,
                        ])>
                            @if($number < $step)
                                <flux:icon.check variant="micro"/>
                            @else
                                {{ $number }}
                            @endif
                        </span>
                        <span class="flex min-w-0 flex-col whitespace-normal">
                            <span class="whitespace-nowrap text-sm font-medium text-zinc-800">{{ $stepLabel }}</span>
                            <span class="text-xs font-normal text-zinc-500 compact:hidden">{{ $stepHint }}</span>
                            <span class="hidden text-xs font-normal text-zinc-500 compact:inline" title="{{ $stepHint }}">{{ $stepHintShort }}</span>
                        </span>
                    </span>
                </flux:button>
            @endforeach
        </nav>
    </flux:card>

    @if($step === 1)
        <flux:tab.group class="max-w-7xl">
            <flux:tabs wire:model="tab">
                @foreach(BudgetType::cases() as $budgetType)
                    <flux:tab :name="$budgetType->slug()">
                        {{ __('budget-plan.edit.tab-headline.'.$budgetType->slug()) }}
                        {{-- a change on the side that is not open would otherwise go unnoticed --}}
                        <flux:badge size="sm" :color="$change_counts[$budgetType->slug()] > 0 ? 'amber' : 'zinc'">{{ $change_counts[$budgetType->slug()] }}</flux:badge>
                    </flux:tab>
                @endforeach
            </flux:tabs>
            @foreach(BudgetType::cases() as $budgetType)
                <flux:tab.panel :name="$budgetType->slug()">
                    <flux:fieldset class="min-w-0">
                        {{-- OP#642: below ~48rem the editor scrolls sideways instead of squeezing its inputs (the
                             fieldset needs min-w-0: browsers size a <fieldset> to its min-content, so it would grow
                             to the grid and push the whole page wide instead); the
                             row menus and tooltips are native popovers, so the scroll box does not clip them --}}
                        <div class="overflow-x-auto">
                            <div class="grid grid-cols-[auto_repeat(7,minmax(0,1fr))] min-w-3xl px-4">
                                <div class="col-span-8 grid grid-cols-subgrid gap-4">
                                    <div class="col-start-2">{{ __('budget-plan.budget-shortname') }}</div>
                                    <div class="col-start-4">{{ __('budget-plan.budget-longname') }}</div>
                                    <div class="col-start-6 col-span-2 text-right">{{ __('budget-plan.budget-value') }}</div>
                                </div>
                                <div class="col-span-8 grid grid-cols-subgrid gap-x-4" wire:sort="sort">
                                    @foreach($root_items[$budgetType->slug()] as $item)
                                        <x-budgetplan.item-group-amendment
                                            :item="$item"
                                            :values="$values"
                                            :changes="$changes"
                                            :amendment-id="$amendment->id"
                                            :sibling-index="$loop->index"
                                            :sibling-count="$loop->count"
                                            :tax-budget-ids="$tax_budget_ids"
                                            :tax-protected-ids="$tax_protected_ids"
                                        />
                                    @endforeach
                                </div>
                                <div class="col-start-1 col-span-4 grid grid-cols-subgrid gap-4">
                                    <div class="col-span-4 flex gap-2 justify-self-start">
                                        <flux:button icon="plus" wire:click="addGroup({{ $budgetType->value }})" variant="subtle">{{ __('budget-plan.edit.new-group') }}</flux:button>
                                        <flux:button icon="plus" wire:click="addRootBudget({{ $budgetType->value }})" variant="subtle">{{ __('budget-plan.edit.new-budget') }}</flux:button>
                                        {{-- as in ⚡plan-edit, on both sides (OP#673); missing titles are drafted as additions --}}
                                        @if(\App\Models\Setting::get('tax.active', false))
                                            <flux:button icon="receipt-percent" wire:click="addTaxBudgets" variant="subtle">{{ __('budget-plan.edit.add-tax-budgets') }}</flux:button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </flux:fieldset>
                </flux:tab.panel>
            @endforeach
        </flux:tab.group>
    @else
        <div class="max-w-7xl space-y-8">
            <div class="max-w-4xl space-y-6">
                <flux:input wire:model.live.blur="name" badge="Optional"
                            :label="__('budget-plan.amendment.name')"
                            :description="__('budget-plan.amendment.name-sub')"/>
                {{-- OP#600: rich text, same toolbar as the project description; saved on blur --}}
                <flux:editor wire:model.live.blur="justification"
                             :label="__('budget-plan.amendment.justification')"
                             :description="__('budget-plan.amendment.justification-sub')"
                             toolbar="heading | bold italic underline strike highlight subscript superscript | bullet ordered blockquote hr | link | align ~ undo redo"/>
            </div>

            <div class="space-y-3">
                <flux:heading>{{ __('budget-plan.amendment.reasons-heading') }}</flux:heading>
                @if($ordered_changes->isEmpty())
                    <flux:text class="italic">{{ __('budget-plan.amendment.no-changes-yet') }}</flux:text>
                @else
                    {{-- OP#586: one list + one editor instead of an editor per change, so an amendment
                         with many changes stays manageable. Only a missing reason is called out. --}}
                    <flux:card class="flex flex-col p-0! overflow-hidden md:flex-row">
                        <div role="listbox" aria-label="{{ __('budget-plan.amendment.reasons-heading') }}"
                             class="flex max-h-[44rem] flex-col gap-1 overflow-y-auto border-b border-zinc-200 p-4 md:w-80 md:shrink-0 md:border-r md:border-b-0">
                            @foreach($ordered_changes as $listedChange)
                                @php
                                    $listedItem = $listedChange->budgetItem;
                                    $changeSummary = $listedChange->action === BudgetItemChangeAction::Modify
                                        ? collect(array_keys($listedChange->diff ?? []))->map(fn (string $field): string => __('budget-plan.amendment.field.'.$field))->implode(', ')
                                        : (! $listedItem->is_group && ! $listedItem->isMount() ? $listedItem->value?->format() : null);
                                @endphp
                                <flux:button wire:key="reason-list-{{ $listedChange->id }}" wire:click="selectChange({{ $listedChange->id }})"
                                             :variant="$selected_change?->id === $listedChange->id ? 'filled' : 'ghost'"
                                             role="option" :aria-selected="$selected_change?->id === $listedChange->id ? 'true' : 'false'"
                                             class="h-auto! w-full justify-start! py-2! text-left">
                                    <span class="flex min-w-0 flex-col gap-0.5">
                                        <span class="truncate text-sm font-medium text-zinc-800">{{ $listedItem->short_name }} {{ $listedItem->name }}</span>
                                        <span class="truncate text-xs font-normal text-zinc-500">{{ $listedChange->action->label() }}{{ filled($changeSummary) ? ' · '.$changeSummary : '' }}</span>
                                        @if(blank($listedChange->reason))
                                            <span class="text-xs font-normal italic text-amber-700">{{ __('budget-plan.amendment.reason-missing') }}</span>
                                        @endif
                                    </span>
                                </flux:button>
                            @endforeach
                        </div>

                        {{-- every change keeps its own editor and only the selected one is shown: swapping
                             a single editor's binding re-mounted it on each pick, which flickered --}}
                        @foreach($ordered_changes as $detailChange)
                            <div wire:key="reason-detail-{{ $detailChange->id }}"
                                 @class(['min-w-0 flex-1 flex-col gap-4 p-6', 'flex' => $selected_change?->id === $detailChange->id, 'hidden' => $selected_change?->id !== $detailChange->id])>
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:badge size="sm" :color="$detailChange->action->color()">{{ $detailChange->action->label() }}</flux:badge>
                                    <flux:heading>{{ $detailChange->budgetItem->short_name }} — {{ $detailChange->budgetItem->name }}</flux:heading>
                                </div>
                                <x-budgetplan.amendment-change-detail :change="$detailChange" :item="$detailChange->budgetItem"/>
                                {{-- OP#600: compact toolbar; saved on blur like every other field here --}}
                                <flux:editor wire:model.live.blur="reasonInputs.{{ $detailChange->id }}"
                                             :placeholder="__('budget-plan.amendment.reason-placeholder')"
                                             toolbar="bold italic | bullet ordered | link"
                                             class="**:data-[slot=content]:min-h-[240px]!"/>
                                <flux:error name="reasonInputs.{{ $detailChange->id }}"/>
                                <div class="flex flex-wrap justify-between gap-2">
                                    <flux:button variant="outline" icon="arrow-left" wire:click="selectSiblingChange(-1)">{{ __('budget-plan.amendment.reason-previous') }}</flux:button>
                                    <flux:button variant="outline" icon:trailing="arrow-right" wire:click="selectNextOpenChange">{{ __('budget-plan.amendment.reason-next-open') }}</flux:button>
                                </div>
                            </div>
                        @endforeach
                    </flux:card>
                @endif
            </div>
        </div>
    @endif

    {{-- OP#586: the amendment's balance and the step's actions, at the end of each step --}}
    <flux:card class="flex max-w-7xl flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap items-baseline gap-x-6 gap-y-1 text-sm text-zinc-600">
            <span class="font-medium text-zinc-800">{{ __('budget-plan.amendment.delta-heading') }}</span>
            <span>{{ __('budget-plan.amendment.delta-income') }} <strong class="text-zinc-900">{{ $delta_summary['income']->format() }}</strong></span>
            <span>{{ __('budget-plan.amendment.delta-expense') }} <strong class="text-zinc-900">{{ $delta_summary['expense']->format() }}</strong></span>
            <span>{{ __('budget-plan.amendment.delta-saldo') }}
                <strong @class(['text-red-600' => $delta_summary['saldo']->isNegative(), 'text-zinc-900' => ! $delta_summary['saldo']->isNegative()])>{{ $delta_summary['saldo']->format() }}</strong>
            </span>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($step === 1)
                <flux:button variant="primary" icon:trailing="arrow-right" wire:click="goToStep(2)">{{ __('budget-plan.amendment.step.next') }}</flux:button>
            @else
                <flux:button variant="outline" icon="arrow-left" wire:click="goToStep(1)">{{ __('budget-plan.amendment.step.back') }}</flux:button>
                <flux:button variant="primary" :href="route('budget-plan.view', $amendment->id)" wire:navigate>{{ __('budget-plan.amendment.step.finish') }}</flux:button>
            @endif
        </div>
    </flux:card>

    {{-- OP#638: same confirmation as the plan editor; passing the amendment id switches it to
         drafting one `delete` change row per title instead of removing anything --}}
    <livewire:budget-plan.delete-subtree-modal :plan-id="$plan_id" :amendment-id="$amendment_id"/>
    {{-- OP#596: only this amendment's own additions can be turned into a mount --}}
    <livewire:budget-plan.mount-plan-modal :plan-id="$plan_id" :amendment-id="$amendment_id"/>
</div>
