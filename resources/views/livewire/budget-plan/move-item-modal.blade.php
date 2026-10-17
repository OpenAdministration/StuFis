{{-- OP#637: the wrapper opens the modal on the same move-item event the component's #[On]
     listener arms on — one $dispatch in the row menu, because the CSP Alpine build cannot parse
     two statements. @close disarms, so the next opening shows the skeleton until armed. --}}
<div x-on:move-item.window="$dispatch('modal-show', { name: 'move-item' })">
    <flux:modal name="move-item" class="md:w-[28rem]" @close="disarm">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('budget-plan.edit.move-heading') }}</flux:heading>
            <flux:text>{{ __('budget-plan.edit.move-sub') }}</flux:text>

            @if($candidates === null)
                <div class="flex flex-col gap-3">
                    <div class="h-10 w-full animate-pulse rounded-lg bg-zinc-200 dark:bg-zinc-700"></div>
                    <div class="h-9 w-28 self-end animate-pulse rounded-lg bg-zinc-200 dark:bg-zinc-700"></div>
                </div>
            @else
                <div class="space-y-4">
                    {{-- deferred, not .live: a pick costs no round trip; it travels with "Verschieben" --}}
                    <flux:select variant="listbox" searchable wire:model="target" :placeholder="__('budget-plan.edit.move-pick')">
                        @foreach($candidates as $candidate)
                            <flux:select.option wire:key="move-cand-{{ $candidate['id'] }}" value="{{ $candidate['id'] }}"
                                                :disabled="$candidate['disabled']">
                                <span @class(['pl-5' => $candidate['depth'] === 1, 'pl-10' => $candidate['depth'] === 2, 'pl-15' => $candidate['depth'] >= 3])>{{ $candidate['label'] }}</span>
                            </flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="flex justify-end gap-2">
                        <flux:modal.close>
                            <flux:button variant="ghost">{{ __('budget-plan.fiscal-year.cancel') }}</flux:button>
                        </flux:modal.close>
                        {{-- enabled client-side from the deferred binding, again without a round trip --}}
                        <flux:button wire:click="moveItem" variant="primary" x-bind:disabled="! $wire.target">
                            {{ __('budget-plan.edit.move-confirm') }}
                        </flux:button>
                    </div>
                </div>
            @endif
        </div>
    </flux:modal>
</div>
