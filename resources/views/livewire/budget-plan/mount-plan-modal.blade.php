{{-- same arming pattern as move-item-modal.blade.php, on the mount-plan event --}}
<div x-on:mount-plan.window="$dispatch('modal-show', { name: 'mount-plan' })">
    <flux:modal name="mount-plan" class="md:w-96" @close="disarm">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('budget-plan.edit.mount-heading') }}</flux:heading>
            <flux:text>{{ __('budget-plan.edit.mount-sub') }}</flux:text>

            @if($candidates === null)
                {{-- skeleton while the cycle-filtered candidate list loads --}}
                <div class="flex flex-col gap-3">
                    <div class="h-10 w-full animate-pulse rounded-lg bg-zinc-200 dark:bg-zinc-700"></div>
                    <div class="h-9 w-28 self-end animate-pulse rounded-lg bg-zinc-200 dark:bg-zinc-700"></div>
                </div>
            @else
                <div class="space-y-4">
                    {{-- deferred, not .live: a pick costs no round trip; it travels with "Einbinden" --}}
                    <flux:select wire:model="referencedPlanId" :placeholder="__('budget-plan.edit.mount-pick')">
                        @foreach($candidates as $candidate)
                            <flux:select.option wire:key="mount-cand-{{ $candidate['id'] }}" value="{{ $candidate['id'] }}">{{ $candidate['label'] }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="flex justify-end gap-2">
                        <flux:modal.close>
                            <flux:button variant="ghost">{{ __('budget-plan.fiscal-year.cancel') }}</flux:button>
                        </flux:modal.close>
                        {{-- enabled client-side from the deferred binding, again without a round trip --}}
                        <flux:button wire:click="convertToMount" variant="primary" x-bind:disabled="! $wire.referencedPlanId">
                            {{ __('budget-plan.edit.mount-confirm') }}
                        </flux:button>
                    </div>
                </div>
            @endif
        </div>
    </flux:modal>
</div>
