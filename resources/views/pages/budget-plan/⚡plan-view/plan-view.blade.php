@php use App\Models\Enums\BudgetType; @endphp

<div class="space-y-6">
    <x-intro>
        <x-slot:headline>{{ __('budget-plan.view.headline') }} · {{ $plan->label() }}</x-slot:headline>
        <x-slot:subHeadline>
            <span class="inline-flex flex-wrap items-center gap-2">
                <flux:badge :color="$plan->state->color()" size="sm">{{ $plan->state->label() }}</flux:badge>
                @if($plan->fiscalYear)
                    <span>{{ __('budget-plan.fiscal-year') }}: {{ $plan->fiscalYear->label() }}</span>
                @endif
                @unless($plan->isAmendment())
                    {{-- OP#588: read-only now that capture moved into the state-change modal —
                         resolution_date/approval_date have no editor of their own any more, so
                         this header is their only display surface (mirrors the fiscal-year span
                         above rather than inventing a new layout) --}}
                    <span>{{ __('budget-plan.edit.resolution-date') }}: {{ $plan->resolution_date?->format('d.m.Y') ?? '—' }}</span>
                    <span>{{ __('budget-plan.edit.approval-date') }}: {{ $plan->approval_date?->format('d.m.Y') ?? '—' }}</span>
                @endunless
            </span>
        </x-slot:subHeadline>
        <x-slot:button>
            <flux:dropdown>
                <flux:button icon:trailing="chevron-down"
                             variant="primary">{{ __('budget-plan.view.actions') }}</flux:button>
                <flux:menu>
                    @if(! $plan->isAmendment())
                        {{-- F7 (OP#581): moved here from a standalone header button so it lives
                             alongside the plan's other actions --}}
                        @if($can_create_amendment)
                            <flux:menu.item icon="document-plus" wire:click="createAmendment">
                                {{ __('budget-plan.amendment.create') }}
                            </flux:menu.item>
                        @else
                            <flux:tooltip :content="__('budget-plan.amendment.create-not-possible')">
                                <div>
                                    <flux:menu.item icon="document-plus" disabled>{{ __('budget-plan.amendment.create') }}</flux:menu.item>
                                </div>
                            </flux:tooltip>
                        @endif
                        <flux:menu.separator/>
                    @endif
                    @if($plan->isAmendment())
                        {{-- an amendment is only editable through its dedicated editor, and only while Draft (see BudgetPlan::isEditable()) --}}
                        @if($plan->isEditable())
                            <flux:menu.item icon="pencil"
                                            :href="route('budget-plan.amendment.edit', [$plan->parent_plan_id, $plan->id])" wire:navigate>{{ __('budget-plan.view.edit') }}</flux:menu.item>
                        @else
                            <flux:menu.item icon="pencil" disabled>{{ __('budget-plan.view.edit') }}</flux:menu.item>
                        @endif
                    @elseif($plan->isEditable())
                        <flux:menu.item icon="pencil"
                                        :href="route('budget-plan.edit', $plan->id)">{{ __('budget-plan.view.edit') }}</flux:menu.item>
                    @else
                        {{-- F8 (OP#581): frozen from Approved onward — the plan is meant to be a
                             stable, agreed-upon document past that point --}}
                        <flux:tooltip :content="__('budget-plan.view.edit-not-possible', ['state' => $plan->state->label()])">
                            <div>
                                <flux:menu.item icon="pencil" disabled>{{ __('budget-plan.view.edit') }}</flux:menu.item>
                            </div>
                        </flux:tooltip>
                    @endif
                    @unless($plan->isAmendment())
                        {{-- OP#652: the editor's Saldo tab (Anfangsbestand, Konten/Kassen) stays editable in
                             every state, unlike "Bearbeiten" above; an amendment reads its parent's. Other finance
                             users see it disabled, regular users not at all --}}
                        @can('update-options', $plan)
                            <flux:menu.item icon="cog-6-tooth"
                                            :href="route('budget-plan.edit', ['plan_id' => $plan->id, 'tab' => 'balance'])" wire:navigate>{{ __('budget-plan.view.options') }}</flux:menu.item>
                        @elsecan('finance', \App\Models\User::class)
                            <flux:tooltip :content="__('budget-plan.view.options-not-allowed')">
                                <div>
                                    <flux:menu.item icon="cog-6-tooth" disabled>{{ __('budget-plan.view.options') }}</flux:menu.item>
                                </div>
                            </flux:tooltip>
                        @endcan
                    @endunless
                    {{-- the officer role directly, not the 'update' ability: 'update' now also
                         requires the plan to still be editable (Draft/Resolved), but a workflow
                         transition (e.g. Approved -> Active) must stay reachable past that point too --}}
                    @can('budget-officer', \App\Models\User::class)
                        <flux:menu.item icon="arrow-path" x-on:click="$flux.modal('state-modal').show()">
                            {{ __('budget-plan.view.change-state') }}
                        </flux:menu.item>
                    @endcan
                    @if(! $plan->isAmendment())
                        @can('create', \App\Models\BudgetPlan::class)
                            {{-- duplication is "create from an existing plan": deep-link into the create flow with this plan preselected as the clone source --}}
                            <flux:menu.item icon="document-duplicate" :href="route('budget-plan.create', ['source' => $plan->id])" wire:navigate>{{ __('budget-plan.view.duplicate') }}</flux:menu.item>
                        @endcan
                    @endif
                    {{-- downloads must be real navigations (file responses), so no wire:navigate here --}}
                    <flux:menu.submenu icon="arrow-down-tray" :heading="__('budget-plan.view.export')">
                        <flux:menu.item icon="table-cells" :href="route('budget-plan.export', [$plan->id, 'xlsx'])">
                            {{ __('budget-plan.view.export.excel') }}
                        </flux:menu.item>
                        <flux:menu.item icon="table-cells" :href="route('budget-plan.export', [$plan->id, 'ods'])">
                            {{ __('budget-plan.view.export.ods') }}
                        </flux:menu.item>
                        @if(\App\Models\Setting::get('datev', false))
                            @can('download', \App\Exports\Datev\DatevExport::class)
                                <flux:menu.item icon="banknotes" :href="route('datev.export', ['planId' => $plan->id])">
                                    {{ __('budget-plan.view.export.datev') }}
                                </flux:menu.item>
                            @endcan
                        @endif
                    </flux:menu.submenu>
                    @can('budget-officer', \App\Models\User::class)
                        <flux:menu.separator/>
                        {{-- a native window.confirm() would be the only non-Flux dialog left in the
                             app (and is unstyleable), so this goes through a flux:modal like every
                             other confirmation — same pattern as ⚡show-project's delete-modal --}}
                        <flux:menu.item icon="trash" variant="danger"
                                        x-on:click="$flux.modal('delete-plan-modal').show()">
                            {{ __('budget-plan.view.delete') }}
                        </flux:menu.item>
                    @endcan
                </flux:menu>
            </flux:dropdown>
        </x-slot:button>
    </x-intro>

    @if($amendment_overdue)
        <flux:callout color="amber" icon="exclamation-triangle" inline>
            <flux:callout.heading>{{ __('budget-plan.amendment.overdue-heading') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('budget-plan.amendment.overdue-text', ['date' => $plan->activation_date->format('d.m.Y')]) }}
            </flux:callout.text>
        </flux:callout>
    @endif

    @if($open_amendments->isNotEmpty())
        <flux:callout color="zinc" icon="document-text" inline>
            <flux:callout.heading>{{ __('budget-plan.amendment.open-heading') }}</flux:callout.heading>
            <flux:callout.text>
                <ul class="list-disc list-inside space-y-1">
                    @foreach($open_amendments as $amendment)
                        <li>
                            <flux:link :href="route('budget-plan.view', $amendment->id)" wire:navigate>
                                {{ $amendment->label() }} — {{ $amendment->state->label() }}
                            </flux:link>
                            @can('update', $amendment)
                                @if($amendment->isEditable())
                                    ·
                                    <flux:link :href="route('budget-plan.amendment.edit', [$plan->id, $amendment->id])" wire:navigate>
                                        {{ __('budget-plan.amendment.continue-editing') }}
                                    </flux:link>
                                @endif
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif

    @if($plan->isAmendment())
        <div class="max-w-3xl space-y-6">
            {{-- OP#588: read-only now that capture moved into the state-change modal — nothing
                 here is editable any more, so (unlike the pre-OP#588 version) this is always the
                 same unconditional display, never a $dates_editable-gated input. --}}
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-sm text-gray-500">{{ __('budget-plan.edit.approval-date') }}</dt>
                    <dd>{{ $plan->approval_date?->format('d.m.Y') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-500">{{ __('budget-plan.amendment.activation-date') }}</dt>
                    <dd>{{ $plan->activation_date?->format('d.m.Y') ?? '—' }}</dd>
                </div>
            </dl>

            @if(filled($plan->justification))
                <div>
                    <flux:heading size="sm">{{ __('budget-plan.amendment.justification') }}</flux:heading>
                    {{-- OP#600: rich text, cleaned by EditorHtml on save and output (OP#668) --}}
                    <div class="mt-1 prose prose-sm max-w-none wrap-break-word prose-p:my-2 prose-ul:my-2 prose-ol:my-2 prose-li:my-1"><x-editor-html :html="$plan->justification"/></div>
                </div>
            @endif

            <x-budgetplan.amendment-delta-summary :summary="$delta_summary"/>
        </div>

        {{-- The two ways to read an amendment, switchable in place: the diff (what changed) and
             the full plan with those changes marked (where it changed). Same data, so this is a
             plain view toggle rather than two pages — .live because the merged tree is only built
             server-side once actually selected (see with()). --}}
        {{-- the wrapping flex keeps the segmented group at its content width instead of stretching
             it across the page --}}
        <div class="flex">
            <flux:radio.group wire:model.live="amendmentView" variant="segmented" size="sm"
                              :label="__('budget-plan.amendment.view-toggle.label')">
                <flux:radio value="diff" icon="arrows-right-left" :label="__('budget-plan.amendment.view-toggle.diff')"/>
                <flux:radio value="full" icon="list-bullet" :label="__('budget-plan.amendment.view-toggle.full')"/>
            </flux:radio.group>
        </div>

        @if($amendment_tree !== null)
            <div class="max-w-7xl space-y-2">
                <flux:heading size="sm">{{ __('budget-plan.amendment.full-heading') }}</flux:heading>
                <flux:text class="text-sm">{{ __('budget-plan.amendment.full-sub') }}</flux:text>

                <flux:tab.group>
                    <flux:tabs class="sticky top-0 z-10 bg-gray-50 dark:bg-zinc-900">
                        {{-- the badge counts this side's changed titles, so a side that is untouched
                             is recognisable without opening it --}}
                        <flux:tab name="in">
                            {{ __('budget-plan.edit.tab-headline.in') }}
                            <x-budgetplan.amendment-change-count :counts="$amendment_change_counts['in']"/>
                        </flux:tab>
                        <flux:tab name="out">
                            {{ __('budget-plan.edit.tab-headline.out') }}
                            <x-budgetplan.amendment-change-count :counts="$amendment_change_counts['out']"/>
                        </flux:tab>
                    </flux:tabs>

                    @foreach(BudgetType::cases() as $budgetType)
                        @php
                            $rows = $amendment_tree[$budgetType->slug()];
                            $totals = $amendment_totals[$budgetType->slug()];
                            $totalDelta = $totals['after']->subtract($totals['before']);
                        @endphp
                        <flux:tab.panel :name="$budgetType->slug()" class="pt-4">
                            <div
                                class="sm:px-6"
                                x-data="budgetCollapse('budget-collapse-{{ $plan->id }}-{{ $budgetType->slug() }}')"
                                data-group-ids="@json($rows->where('is_group', true)->pluck('id')->values())"
                            >
                                {{-- same toolbar as an original plan's tree: the search always shows,
                                     the collapse-all/expand-all pair only when this side has groups
                                     to fold --}}
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <flux:input size="sm" class="max-w-xs" icon="magnifying-glass" clearable
                                                x-model="search"
                                                :placeholder="__('budget-plan.view.search-placeholder')"
                                                :aria-label="__('budget-plan.view.search')"/>
                                    @if($rows->where('is_group', true)->isNotEmpty())
                                        <div class="flex gap-2">
                                            <flux:button size="xs" variant="subtle" icon="arrows-pointing-in"
                                                         x-on:click="collapseAll()"
                                                         x-bind:disabled="collapsed.length === allGroupIds.length">
                                                {{ __('budget-plan.view.collapse-all') }}
                                            </flux:button>
                                            <flux:button size="xs" variant="subtle" icon="arrows-pointing-out"
                                                         x-on:click="expandAll()"
                                                         x-bind:disabled="collapsed.length === 0">
                                                {{ __('budget-plan.view.expand-all') }}
                                            </flux:button>
                                        </div>
                                    @endif
                                </div>
                                <div class="mt-8 flow-root">
                                    <div class="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
                                        <div class="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
                                            <div class="overflow-hidden shadow-sm outline-1 outline-black/5 sm:rounded-lg">
                                                <table class="relative min-w-full divide-y divide-gray-300 overflow-y-auto">
                                                    <thead class="bg-white">
                                                    <tr class="even:bg-gray-50 text-sm font-medium text-gray-900">
                                                        <th scope="col" class="py-3.5 pr-3 pl-4 text-left sm:pl-6">
                                                            {{ __('budget-plan.budget-shortname') }}
                                                        </th>
                                                        <th scope="col" class="px-3 py-3.5 text-left">
                                                            {{ __('budget-plan.budget-longname') }}
                                                        </th>
                                                        <th scope="col" class="py-3.5">
                                                            {{-- kind icon column --}}
                                                        </th>
                                                        <th scope="col" class="px-3 py-3.5 text-right">
                                                            <span class="inline-flex items-center justify-end gap-1">
                                                                {{ __('budget-plan.amendment.col.before') }}
                                                                <flux:tooltip toggleable>
                                                                    <flux:button icon="information-circle" size="xs" variant="subtle"/>
                                                                    <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                                                                        {{ __('budget-plan.amendment.col.before-hint') }}
                                                                    </flux:tooltip.content>
                                                                </flux:tooltip>
                                                            </span>
                                                        </th>
                                                        <th scope="col" class="px-3 py-3.5 text-right">
                                                            <span class="inline-flex items-center justify-end gap-1">
                                                                {{ __('budget-plan.amendment.col.after') }}
                                                                <flux:tooltip toggleable>
                                                                    <flux:button icon="information-circle" size="xs" variant="subtle"/>
                                                                    <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                                                                        {{ __('budget-plan.amendment.col.after-hint') }}
                                                                    </flux:tooltip.content>
                                                                </flux:tooltip>
                                                            </span>
                                                        </th>
                                                        <th scope="col" class="px-3 py-3.5 text-right sm:pr-6">
                                                            <span class="inline-flex items-center justify-end gap-1">
                                                                {{ __('budget-plan.amendment.col.delta') }}
                                                                <flux:tooltip toggleable>
                                                                    <flux:button icon="information-circle" size="xs" variant="subtle"/>
                                                                    <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                                                                        {{ __('budget-plan.amendment.col.delta-hint') }}
                                                                    </flux:tooltip.content>
                                                                </flux:tooltip>
                                                            </span>
                                                        </th>
                                                    </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-gray-200 bg-white">
                                                        @forelse($rows as $item)
                                                            <x-budgetplan.amendment-row :item="$item" :tax-budget-ids="$tax_budget_ids"/>
                                                        @empty
                                                            <tr>
                                                                <td colspan="6" class="px-3 py-4 text-sm italic text-gray-500">
                                                                    {{ __('budget-plan.amendment.full-empty') }}
                                                                </td>
                                                            </tr>
                                                        @endforelse
                                                        {{-- every row above is x-show'd away when the
                                                             search matches nothing, which would
                                                             otherwise leave a bare table --}}
                                                        <tr x-show="noMatches()" x-cloak>
                                                            <td colspan="6" class="px-3 py-4 text-sm italic text-gray-500">
                                                                {{ __('budget-plan.view.search-no-results') }}
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                    @if($rows->isNotEmpty())
                                                        <tfoot class="bg-gray-50 text-sm font-semibold text-gray-900">
                                                        <tr>
                                                            <th scope="row" colspan="3" class="px-3 py-3.5 pl-4 text-left sm:pl-6">
                                                                <span class="inline-flex items-center gap-1">
                                                                    {{ __('budget-plan.amendment.col.total') }}
                                                                    <flux:tooltip toggleable>
                                                                        <flux:button icon="information-circle" size="xs" variant="subtle"/>
                                                                        <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                                                                            {{ __('budget-plan.amendment.col.total-hint') }}
                                                                        </flux:tooltip.content>
                                                                    </flux:tooltip>
                                                                </span>
                                                            </th>
                                                            <td class="px-3 py-3.5 text-right">{{ $totals['before']->format() }}</td>
                                                            <td class="px-3 py-3.5 text-right">{{ $totals['after']->format() }}</td>
                                                            <td class="px-3 py-3.5 text-right sm:pr-6">
                                                                @unless($totalDelta->isZero())
                                                                    <span @class([
                                                                        'text-green-700 dark:text-green-400' => $totalDelta->isPositive(),
                                                                        'text-red-700 dark:text-red-400' => $totalDelta->isNegative(),
                                                                    ])>{{ $totalDelta->isPositive() ? '+' : '' }}{{ $totalDelta->format() }}</span>
                                                                @endunless
                                                            </td>
                                                        </tr>
                                                        </tfoot>
                                                    @endif
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </flux:tab.panel>
                    @endforeach
                </flux:tab.group>
            </div>
        @else
            <div class="max-w-3xl">
                <flux:heading size="sm">{{ __('budget-plan.amendment.diff-heading') }}</flux:heading>
                @if($amendment_changes->isEmpty())
                    <flux:text class="mt-2 italic text-gray-500">{{ __('budget-plan.amendment.no-changes-yet') }}</flux:text>
                @else
                    <div class="mt-2 divide-y divide-gray-200 rounded-lg outline-1 outline-black/5">
                        @foreach($amendment_changes as $change)
                            @php $changedItem = $change->budgetItem; @endphp
                            <div class="p-4 space-y-2">
                                <div class="flex items-center gap-2">
                                    <flux:badge size="sm" :color="$change->action->color()">{{ $change->action->label() }}</flux:badge>
                                    <span class="font-medium">{{ $changedItem?->short_name }} — {{ $changedItem?->name }}</span>
                                </div>
                                <x-budgetplan.amendment-change-detail :change="$change" :item="$changedItem"/>
                                @if(filled($change->reason))
                                    {{-- OP#600: rich text, cleaned by EditorHtml on save and output (OP#668) --}}
                                    <div class="text-sm">
                                        <span class="font-medium">{{ __('budget-plan.amendment.reason-label') }}:</span>
                                        <div class="prose prose-sm max-w-none wrap-break-word prose-p:my-1 prose-ul:my-1 prose-ol:my-1"><x-editor-html :html="$change->reason"/></div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    @else
    <div class="mt-5 grid max-w-7xl grid-cols-1 gap-5 md:grid-cols-3">
        <x-budgetplan.side-summary :heading="__('budget-plan.view.summary.income')"
                                   :totals="$plan_totals[BudgetType::INCOME->slug()]" :type="BudgetType::INCOME"/>
        <x-budgetplan.side-summary :heading="__('budget-plan.view.summary.expense')"
                                   :totals="$plan_totals[BudgetType::EXPENSE->slug()]" :type="BudgetType::EXPENSE"/>
        <x-budgetplan.balance-summary :income="$plan_totals[BudgetType::INCOME->slug()]"
                                      :expense="$plan_totals[BudgetType::EXPENSE->slug()]"
                                      :opening="$opening_balance"/>
    </div>

    {{-- Budgetplan table --}}
    <flux:tab.group class="max-w-7xl">
        <flux:tabs class="sticky top-0 z-10 bg-gray-50 dark:bg-zinc-900">
            <flux:tab name="in">
                {{ __('budget-plan.edit.tab-headline.in') }}
            </flux:tab>
            <flux:tab name="out">
                {{ __('budget-plan.edit.tab-headline.out') }}
            </flux:tab>
        </flux:tabs>

        @foreach(BudgetType::cases() as $budgetType)
            <flux:tab.panel :name="$budgetType->slug()" class="pt-4">
                <div
                    class="sm:px-6"
                    x-data="budgetCollapse('budget-collapse-{{ $plan->id }}-{{ $budgetType->slug() }}')"
                    data-group-ids="@json($items[$budgetType->slug()]->where('is_group', true)->pluck('id')->values())"
                >
                    {{-- Tree toolbar. The search filters the already-rendered rows client-side
                         (see budgetCollapse) — no round trip, and it keeps working inside a
                         collapsed subtree. Collapse/expand every group at once sits next to it;
                         disabled (not hidden) when already in that state, and absent entirely when
                         the plan side has no groups to fold. --}}
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:input size="sm" class="max-w-xs" icon="magnifying-glass" clearable
                                    x-model="search"
                                    :placeholder="__('budget-plan.view.search-placeholder')"
                                    :aria-label="__('budget-plan.view.search')"/>
                        @if($items[$budgetType->slug()]->where('is_group', true)->isNotEmpty())
                            <div class="flex gap-2">
                                <flux:button size="xs" variant="subtle" icon="arrows-pointing-in"
                                             x-on:click="collapseAll()"
                                             x-bind:disabled="collapsed.length === allGroupIds.length">
                                    {{ __('budget-plan.view.collapse-all') }}
                                </flux:button>
                                <flux:button size="xs" variant="subtle" icon="arrows-pointing-out"
                                             x-on:click="expandAll()"
                                             x-bind:disabled="collapsed.length === 0">
                                    {{ __('budget-plan.view.expand-all') }}
                                </flux:button>
                            </div>
                        @endif
                    </div>
                    <div class="mt-8 flow-root">
                        <div class="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
                            <div class="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
                                <div class="overflow-hidden shadow-sm outline-1 outline-black/5 sm:rounded-lg">
                                    <table class="relative min-w-full divide-y divide-gray-300 overflow-y-auto">
                                        <thead class="bg-white">
                                        <tr class="even:bg-gray-50 text-sm font-medium text-gray-900">
                                            <th scope="col" class="py-3.5 pr-3 pl-4 text-left sm:pl-6">
                                                {{ __('budget-plan.budget-shortname') }}
                                            </th>
                                            <th scope="col" class="px-3 py-3.5 text-left">
                                                {{ __('budget-plan.budget-longname') }}
                                            </th>
                                            <th scope="col" class="py-3.5">
                                                {{-- Sigma column --}}
                                            </th>
                                            <th scope="col" class="px-3 py-3.5 text-right">
                                                <span class="inline-flex items-center justify-end gap-1">
                                                    {{ __('budget-plan.view.col.planned') }}
                                                    <flux:tooltip toggleable>
                                                        <flux:button icon="information-circle" size="xs" variant="subtle"/>
                                                        <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                                                            {{ __('budget-plan.view.col.planned-hint') }}
                                                        </flux:tooltip.content>
                                                    </flux:tooltip>
                                                </span>
                                            </th>
                                            <th scope="col" class="px-3 py-3.5 text-right">
                                                <span class="inline-flex items-center justify-end gap-1">
                                                    {{ __('budget-plan.view.col.booked') }}
                                                    <flux:tooltip toggleable>
                                                        <flux:button icon="information-circle" size="xs" variant="subtle"/>
                                                        <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                                                            {{ __('budget-plan.view.col.booked-hint') }}
                                                        </flux:tooltip.content>
                                                    </flux:tooltip>
                                                </span>
                                            </th>
                                            <th scope="col" class="px-3 py-3.5 text-right sm:pr-6">
                                                <span class="inline-flex items-center justify-end gap-1">
                                                    {{ __('budget-plan.view.col.committed') }}
                                                    <flux:tooltip toggleable>
                                                        <flux:button icon="information-circle" size="xs" variant="subtle"/>
                                                        <flux:tooltip.content class="max-w-[20rem] space-y-2 text-center">
                                                            {{ __('budget-plan.view.col.committed-hint') }}
                                                        </flux:tooltip.content>
                                                    </flux:tooltip>
                                                </span>
                                            </th>
                                        </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-200 bg-white">
                                            @foreach($items[$budgetType->slug()] as $item)
                                                <x-budgetplan.view-row :item="$item" :tax-budget-ids="$tax_budget_ids"/>
                                            @endforeach
                                            {{-- every row above is x-show'd away when the search
                                                 matches nothing, which would otherwise leave a
                                                 bare table --}}
                                            <tr x-show="noMatches()" x-cloak>
                                                <td colspan="6" class="px-3 py-4 text-sm italic text-gray-500">
                                                    {{ __('budget-plan.view.search-no-results') }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </flux:tab.panel>
        @endforeach
    </flux:tab.group>
    @endif

    {{-- state-change modal: its own component, so picking a target state re-renders only the
         dialog rather than this whole page (App\Livewire\BudgetPlan\ChangeStateModal) --}}
    <livewire:budget-plan.change-state-modal :plan-id="$plan->id"/>

    @can('budget-officer', \App\Models\User::class)
        {{-- F5 (OP#589): same checklist pattern as ⚡show-project's delete-modal — a condition row
             per requirement, Confirm disabled until every one holds, rather than a bare
             heading + Cancel/Confirm. --}}
        <flux:modal name="delete-plan-modal" class="md:w-[32rem]">
            <div class="space-y-6">
                <div class="flex items-center gap-3">
                    <div class="shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-red-100">
                        <x-fas-triangle-exclamation class="h-6 w-6 text-red-600"/>
                    </div>
                    <h3 class="text-lg leading-6 font-bold text-gray-900">{{ __('budget-plan.view.delete-modal.heading') }}</h3>
                </div>

                <div class="space-y-2">
                    <p class="text-sm text-gray-500">{{ __('budget-plan.view.delete-modal.intro') }}</p>
                    <ul class="text-sm text-gray-500 space-y-1">
                        <li class="flex items-start gap-2">
                            @if($user_can_delete_plan)
                                <x-fas-circle-check class="w-4 h-4 mt-0.5 shrink-0 fill-green-600"/>
                            @else
                                <x-fas-circle-xmark class="w-4 h-4 mt-0.5 shrink-0 fill-red-600"/>
                            @endif
                            <span>{{ __('budget-plan.view.delete-modal.conditions.role') }}</span>
                        </li>
                        <li class="flex items-start gap-2">
                            @if($plan_deletable)
                                <x-fas-circle-check class="w-4 h-4 mt-0.5 shrink-0 fill-green-600"/>
                            @else
                                <x-fas-circle-xmark class="w-4 h-4 mt-0.5 shrink-0 fill-red-600"/>
                            @endif
                            <span>{{ __('budget-plan.view.delete-modal.conditions.editable-state', ['state' => $plan->state->label()]) }}</span>
                        </li>
                    </ul>
                    <p class="text-sm text-gray-500">{{ __('budget-plan.view.delete-confirm') }}</p>
                </div>

                <div class="flex gap-3">
                    <flux:spacer/>
                    <flux:button x-on:click="$flux.modal('delete-plan-modal').close()" variant="ghost">
                        {{ __('budget-plan.view.delete-modal.cancel') }}
                    </flux:button>
                    <flux:button wire:click="deletePlan" variant="danger" :disabled="! ($user_can_delete_plan && $plan_deletable)">
                        {{ __('budget-plan.view.delete-modal.confirm') }}
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endcan

    {{-- Register the budgetCollapse Alpine component from a nonced inline <script> — the
         mechanism from the Livewire CSP docs' "Working around limitations" section. This
         keeps the component's JS inside its MFC rather than in the shared resources/js
         bundle. @cspNonce emits nonce="…" matching the CSP header (same scoped singleton),
         which is what makes an inline script pass our strict script-src. Full JS is allowed
         here (arrows/spreads) because a nonced <script> is a real script context, not an
         Alpine attribute expression — so the rich logic Alpine's CSP evaluator can't parse
         lives here and the blade keeps only CSP-safe expressions (bare refs, method calls).
         Register on alpine:init, or immediately if Alpine is already up — the latter covers
         wire:navigate INTO this page, where alpine:init already fired on the first page. --}}
    <script @cspNonce>
        const registerBudgetCollapse = () => {
            window.Alpine.data('budgetCollapse', (persistKey) => ({
                collapsed: window.Alpine.$persist([]).as(persistKey),
                allGroupIds: [],

                // Search state. Deliberately NOT persisted and not in the URL: unlike the collapse
                // state, a filter is a momentary way of reading the tree, not a setting.
                search: '',
                /** ids of the rows a running search keeps on screen — matches plus their ancestors */
                matchedIds: [],
                /** {id, ancestorIds, haystack} per row, indexed once so a keystroke is a data walk */
                rows: [],

                init() {
                    this.allGroupIds = JSON.parse(this.$el.dataset.groupIds || '[]');
                    this.rows = [...this.$el.querySelectorAll('tr[data-item-id]')].map(row => ({
                        id: Number(row.dataset.itemId),
                        ancestorIds: JSON.parse(row.dataset.ancestorIds || '[]'),
                        haystack: (row.dataset.search || '').toLowerCase(),
                    }));
                    this.$watch('search', () => this.applySearch());
                },

                /**
                 * Recompute the visible set. A hit pulls its whole ancestor chain along, so a
                 * matching Titel is always shown inside the groups it belongs to rather than
                 * ripped out of the tree.
                 */
                applySearch() {
                    const term = this.search.trim().toLowerCase();
                    if (term === '') {
                        this.matchedIds = [];
                        return;
                    }

                    const keep = new Set();
                    this.rows.forEach(row => {
                        if (!row.haystack.includes(term)) return;
                        keep.add(row.id);
                        row.ancestorIds.forEach(id => keep.add(id));
                    });
                    this.matchedIds = [...keep];
                },

                isSearching() { return this.search.trim() !== ''; },
                noMatches()   { return this.isSearching() ? this.matchedIds.length === 0 : false; },

                toggle(id) {
                    this.collapsed = this.collapsed.includes(id)
                        ? this.collapsed.filter(existing => existing !== id)
                        : [...this.collapsed, id];
                },

                /**
                 * A running search overrides the collapse state entirely — a hit buried in a folded
                 * group has to be reachable without the user unfolding anything first. Clearing the
                 * search restores whatever was collapsed, because that state was never touched.
                 */
                isHidden(row) {
                    if (this.isSearching()) {
                        return !this.matchedIds.includes(Number(row.dataset.itemId));
                    }

                    const ancestors = JSON.parse(row.dataset.ancestorIds || '[]');
                    return ancestors.some(id => this.collapsed.includes(id));
                },

                collapseAll() { this.collapsed = [...this.allGroupIds]; },
                expandAll()   { this.collapsed = []; },
            }));
        };

        window.Alpine
            ? registerBudgetCollapse()
            : document.addEventListener('alpine:init', registerBudgetCollapse);
    </script>
</div>
