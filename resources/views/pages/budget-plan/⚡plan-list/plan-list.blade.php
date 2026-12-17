<div>
    <x-intro>
        <x-slot:headline>{{ __('budget-plan.index.headline') }}</x-slot:headline>
        <x-slot:button>
            <flux:dropdown>
                <flux:button icon:trailing="chevron-down" variant="primary">{{ __('budget-plan.index.button.new') }}</flux:button>
                <flux:menu>
                    <flux:menu.item icon="plus" :href="route('budget-plan.create')">{{ __('budget-plan.budget-plan') }}</flux:menu.item>
                    <flux:menu.item icon="plus" :href="route('fiscal-year.create')">{{ __('budget-plan.fiscal-year') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </x-slot:button>
    </x-intro>

    <div class="mt-6 space-y-6">
        {{-- unassigned plans need attention, so they come first and only when there are any (OP#585) --}}
        @if($orphaned_plans->isNotEmpty())
            <x-budgetplan.index-section
                section="orphaned"
                :default-open="$default_open['orphaned']"
                :label="__('budget-plan.index.orphaned-plans')"
                :plans="$orphaned_plans"
                wire:key="section-orphaned"
            />
        @endif

        @foreach($years as $year)
            <x-budgetplan.index-section
                :section="'year-'.$year->id"
                :default-open="$default_open['year-'.$year->id]"
                :label="__('budget-plan.fiscal-year').': '.$year->label()"
                :plans="$year->budgetPlans"
                :edit-href="route('fiscal-year.edit', $year->id)"
                wire:key="section-year-{{ $year->id }}"
            />
        @endforeach

        @if($years->isEmpty() && $orphaned_plans->isEmpty())
            <flux:text class="italic">{{ __('budget-plan.index.no-plans') }}</flux:text>
        @endif
    </div>

    {{-- planListSection: open/close a section and remember the choice in localStorage, per user,
         for REMEMBER_MS after the last visit (OP#585). A choice is stored together with the default
         it replaced and only counts while that default holds: once a year ends or a plan becomes
         Active, the new default wins. Nonced inline script, registered on alpine:init or at once
         if Alpine is already up (wire:navigate into the page) — same pattern as plan-view. --}}
    <script @cspNonce>
        const registerPlanListSection = () => {
            const STORAGE_KEY = @js('stufis.plan-list.sections.'.auth()->id());
            const REMEMBER_MS = 8 * 60 * 60 * 1000;

            const readChoices = () => {
                try {
                    const stored = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || 'null');
                    if (stored && Date.now() - stored.savedAt < REMEMBER_MS) {
                        return stored.choices || {};
                    }
                } catch (e) {
                    // unreadable or blocked storage: fall back to the defaults
                }
                return {};
            };

            const writeChoices = (choices) => {
                try {
                    if (Object.keys(choices).length === 0) {
                        window.localStorage.removeItem(STORAGE_KEY);
                    } else {
                        window.localStorage.setItem(STORAGE_KEY, JSON.stringify({ savedAt: Date.now(), choices }));
                    }
                } catch (e) {
                    // storage blocked: the toggle still works, it is just not remembered
                }
            };

            window.Alpine.data('planListSection', (section, defaultOpen) => ({
                open: defaultOpen,

                init() {
                    const choices = readChoices();
                    const choice = choices[section];
                    if (choice && choice.default !== defaultOpen) {
                        delete choices[section];
                    } else if (choice) {
                        this.open = choice.open;
                    }
                    // a visit keeps the remembered choices alive
                    writeChoices(choices);
                },

                toggle() {
                    this.open = !this.open;
                    const choices = readChoices();
                    if (this.open === defaultOpen) {
                        delete choices[section];
                    } else {
                        choices[section] = { open: this.open, default: defaultOpen };
                    }
                    writeChoices(choices);
                },

                get expanded() {
                    return this.open ? 'true' : 'false';
                },
            }));
        };

        window.Alpine
            ? registerPlanListSection()
            : document.addEventListener('alpine:init', registerPlanListSection);
    </script>
</div>
