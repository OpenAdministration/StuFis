<div>
    {{-- state-change modal: lists only the transitions allowed from the current state --}}
    <flux:modal name="state-modal" class="min-w-96">
        <div>
            <flux:heading size="lg">{{ __('budget-plan.view.state-modal.heading') }}</flux:heading>
            @php $transitions = $plan->state->transitionableStateInstances(); @endphp
            @if(count($transitions) === 0)
                <flux:text class="mt-4">{{ __('budget-plan.view.state-modal.no-transitions') }}</flux:text>
            @else
                {{-- .live so $newState is synced server-side as soon as it's picked — the optional
                     date field(s) below react to it (see targetState()), with no JS involved --}}
                <flux:select wire:model.live="newState" variant="listbox" class="mt-4"
                             placeholder="{{ __('budget-plan.view.state-modal.placeholder') }}">
                    @foreach($transitions as $state)
                        <flux:select.option :value="$state" :disabled="Auth::user()->cannot('transition-to', [$plan, $state])">
                            <div class="flex items-center gap-2">
                                <x-dynamic-component :component="$state->iconName()" class="size-4"/>
                                {{ $state->label() }}
                            </div>
                        </flux:select.option>
                    @endforeach
                </flux:select>
                @php
                    // OP#589 F2: a select option can't carry a tooltip, so the reason a backward
                    // step is disabled is spelled out underneath instead
                    $lockedByBookings = collect($transitions)->contains(fn ($state) => $plan->state->leavesLiveRange($state))
                        && $plan->hasBookings();
                @endphp
                @if($lockedByBookings)
                    <flux:text class="mt-2" size="sm">{{ __('budget-plan.view.state-modal.locked-by-bookings') }}</flux:text>
                @endif
            @endif
        </div>
        @php
            // OP#588: which of the three optional meta dates (if any) belong to the currently
            // selected target state — never shown together, never on a backward step (see
            // changeState()'s matching $isForwardStep gate), and activation_date stays
            // amendment-only throughout.
            $targetState = $this->targetState();
            $isForwardStep = $targetState && $plan->state->isAdvancement($targetState);
        @endphp
        @if($isForwardStep && $targetState instanceof \App\States\BudgetPlan\Resolved)
            <div class="mt-4">
                <flux:input wire:model="resolution_date" type="date" badge="Optional"
                            :label="__('budget-plan.edit.resolution-date')"/>
            </div>
        @elseif($isForwardStep && $targetState instanceof \App\States\BudgetPlan\Approved)
            <div class="mt-4 grid grid-cols-1 gap-4 @if($plan->isAmendment()) sm:grid-cols-2 @endif">
                <flux:input wire:model="approval_date" type="date" badge="Optional"
                            :label="__('budget-plan.edit.approval-date')"/>
                @if($plan->isAmendment())
                    <flux:input wire:model="activation_date" type="date" badge="Optional"
                                :label="__('budget-plan.amendment.activation-date')"
                                :description="__('budget-plan.amendment.activation-date-hint')"/>
                @endif
            </div>
        @elseif($isForwardStep && $targetState instanceof \App\States\BudgetPlan\Active && $plan->isAmendment() && $plan->activation_date === null)
            <div class="mt-4">
                <flux:input wire:model="activation_date" type="date" badge="Optional"
                            :label="__('budget-plan.amendment.activation-date')"
                            :description="__('budget-plan.amendment.activation-date-hint')"/>
            </div>
        @endif
        @if($targetState && $plan->state->locksPlanOnTransitionTo($targetState))
            {{-- OP#589 F6: past this step the plan can no longer be edited or deleted. The way back
                 stays open until something is booked (F2) — except from a terminal state like
                 Declined, which has no way back at all, so the hint is left out there. --}}
            <flux:callout color="amber" icon="exclamation-triangle" inline class="mt-4">
                <flux:callout.heading>{{ __('budget-plan.view.state-modal.lock-warning-heading') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('budget-plan.view.state-modal.lock-warning-text', ['state' => $targetState->label()]) }}
                    @if($targetState->hasWayBackTo($plan->state))
                        {{ __('budget-plan.view.state-modal.lock-warning-rollback') }}
                    @endif
                </flux:callout.text>
            </flux:callout>
        @endif
        @if ($errors->has('newState'))
            {{-- looped (not a single @error), since a business-rule failure (OP#584) can name
                 more than one offending Titel at once --}}
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 my-4">
                <ul class="list-disc list-inside text-red-600 text-sm space-y-1">
                    @foreach ($errors->get('newState') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="mt-6 flex gap-3">
            <flux:spacer/>
            <flux:button x-on:click="$flux.modal('state-modal').close()" variant="ghost">
                {{ __('budget-plan.view.state-modal.cancel') }}
            </flux:button>
            <flux:button wire:click="changeState" variant="primary" :disabled="count($transitions) === 0">
                {{ __('budget-plan.view.state-modal.save') }}
            </flux:button>
        </div>
    </flux:modal>
</div>
