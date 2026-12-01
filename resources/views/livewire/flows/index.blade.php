<div class="space-y-6" wire:poll.60s.visible>
    <x-ui.page-header :title="__('Obiegi dokumentów')" :subtitle="__('Wieloetapowe sprawy: kto teraz działa, co już zrobione i jakie pliki powstały. Widzisz tylko obiegi, które prowadzisz lub w których masz krok.')">
        <x-slot:actions>
            <flux:button :href="route('flows.guide')" wire:navigate variant="ghost" icon="question-mark-circle">{{ __('Jak to działa?') }}</flux:button>
            <flux:button :href="route('flows.templates')" wire:navigate icon="square-2-stack">{{ __('Szablony') }}</flux:button>
            <flux:button :href="route('flows.create')" wire:navigate variant="primary" icon="plus" data-new-flow>{{ __('Nowy obieg') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="flex flex-wrap items-center gap-2" role="toolbar" aria-label="{{ __('Widok obiegów') }}" data-flow-views>
        <x-ui.pill wire:click="setView('waiting')" :active="$view === 'waiting'" :count="$this->counts['waiting']"><flux:icon name="hand-raised" variant="micro" /> {{ __('Czekają na mnie') }}</x-ui.pill>
        <x-ui.pill wire:click="setView('leading')" :active="$view === 'leading'" :count="$this->counts['leading']"><flux:icon name="flag" variant="micro" /> {{ __('Prowadzę') }}</x-ui.pill>
        <x-ui.pill wire:click="setView('taking_part')" :active="$view === 'taking_part'" :count="$this->counts['taking_part']"><flux:icon name="users" variant="micro" /> {{ __('Biorę udział') }}</x-ui.pill>
        <x-ui.pill wire:click="setView('ended')" :active="$view === 'ended'"><flux:icon name="archive-box" variant="micro" /> {{ __('Zakończone') }}</x-ui.pill>
    </div>

    <div class="grid gap-3" wire:loading.class="opacity-60" wire:target="setView">
        @forelse ($this->flows as $flow)
            @php($p = $flow->progress())
            @php($mine = $flow->steps->where('status', 'active')->whereIn('assignee', $myKeys))
            <a href="{{ route('flows.show', $flow) }}" wire:navigate wire:key="f-{{ $flow->id }}" data-flow-row
               class="group block rounded-mci border border-zinc-200 bg-white p-4 transition hover:border-zinc-300 hover:shadow-sm dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-zinc-900 group-hover:underline dark:text-white">{{ $flow->title }}</span>
                    <flux:badge size="sm" :color="$flow->statusColor()">{{ $flow->statusLabel() }}</flux:badge>
                    @if ($mine->isNotEmpty())
                        <flux:badge size="sm" color="amber" icon="hand-raised">{{ __('Twój krok: :name', ['name' => $mine->first()->name]) }}</flux:badge>
                    @endif
                </div>
                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500">
                    <span class="inline-flex items-center gap-1"><flux:icon name="flag" variant="micro" class="size-3" /> {{ $flow->owner?->name ?? __('—') }}</span>
                    @if ($flow->isOpen())
                        <span>{{ __('Etap :n z :of', ['n' => $flow->current_stage, 'of' => $flow->stageCount()]) }}:
                            {{ $flow->steps->where('status', 'active')->pluck('name')->join(', ') }}</span>
                    @endif
                    @if ($flow->event)
                        <span class="inline-flex items-center gap-1"><flux:icon name="calendar-days" variant="micro" class="size-3" /> {{ $flow->event->title }}</span>
                    @endif
                    <span>{{ $flow->updated_at->diffForHumans() }}</span>
                </div>
                <div class="mt-2 flex items-center gap-2">
                    <div class="h-1.5 max-w-xs flex-1 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                        <div class="h-full rounded-full bg-primary" style="width: {{ $p['total'] ? round($p['done'] / $p['total'] * 100) : 0 }}%"></div>
                    </div>
                    <span class="text-xs tabular-nums text-zinc-500">{{ $p['done'] }}/{{ $p['total'] }}</span>
                </div>
            </a>
        @empty
            <flux:card>
                <x-ui.empty-state icon="document-duplicate"
                    :title="$view === 'waiting' ? __('Nic na Ciebie nie czeka') : __('Brak obiegów')"
                    :description="__('Obieg to sprawa w kilku krokach, np. pismo wychowawcy → opinia psychologa → wysyłka do poradni. Każdy krok trafia do zadań właściwej osoby.')" />
            </flux:card>
        @endforelse
    </div>
</div>
