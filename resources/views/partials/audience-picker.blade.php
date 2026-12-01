{{-- Audience picker (App\Livewire\Concerns\WithAudiencePicker): whole school, roles, groups, people. --}}
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <flux:heading size="lg">{{ $heading }}</flux:heading>
        <flux:text>{{ $hint }}</flux:text>
    </div>
    @if ($audience)
        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearAudience">{{ __('Wyczyść') }}</flux:button>
    @endif
</div>

<div class="flex flex-wrap gap-2">
    @if ($this->canTargetSchool)
        <x-ui.pill wire:click="toggle('everyone')" :active="in_array('everyone', $audience)">
            <flux:icon name="building-library" variant="micro" /> {{ __('Cała szkoła') }}
        </x-ui.pill>
        @foreach ($this->audienceRoles() as $role)
            <x-ui.pill wire:click="toggle('role:{{ $role->value }}')" :active="in_array('role:'.$role->value, $audience)">
                {{ $role->label() }}
            </x-ui.pill>
        @endforeach
    @endif
    <x-ui.pill wire:click="selectMyGroups">
        <flux:icon name="sparkles" variant="micro" /> {{ __('Moje grupy') }}
    </x-ui.pill>
</div>

<div class="space-y-2">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:label>{{ __('Grupy') }}</flux:label>
        @if ($this->groups->count() > 12)
            <flux:input wire:model.live.debounce.200ms="groupFilter" size="sm" icon="magnifying-glass" :placeholder="__('Filtruj')" class="max-w-48" />
        @endif
    </div>
    <div class="flex flex-wrap gap-2">
        @forelse ($this->groups->filter(fn ($g) => $groupFilter === '' || str_contains(mb_strtolower($g->name), mb_strtolower($groupFilter))) as $group)
            <x-ui.pill wire:key="g-{{ $group->id }}" wire:click="toggle('group:{{ $group->id }}')" :active="in_array('group:'.$group->id, $audience)">
                <span class="size-2 rounded-full" style="background: {{ $group->color ?: '#a1a1aa' }}"></span>
                {{ $group->name }}
            </x-ui.pill>
        @empty
            <flux:text size="sm">{{ __('Nie możesz wysyłać do żadnej grupy — dodaj odbiorców imiennie.') }}</flux:text>
        @endforelse
    </div>
    <flux:checkbox wire:model.live="includeSubgroups" :label="__('Uwzględnij podgrupy zaznaczonych grup')" />
</div>

<div class="space-y-2">
    <flux:label>{{ __('Osoby') }}</flux:label>
    <div class="relative">
        <flux:input wire:model.live.debounce.250ms="peopleSearch" icon="user-plus" :placeholder="__('Dodaj osobę — wpisz imię lub nazwisko')" autocomplete="off" />
        @if ($this->peopleResults->isNotEmpty())
            <div class="mci-fade-up absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-mci border border-zinc-200 bg-white shadow-lg dark:border-zinc-600 dark:bg-zinc-800">
                @foreach ($this->peopleResults as $person)
                    <button type="button" wire:key="pr-{{ $person->id }}" wire:click="addPerson({{ $person->id }})"
                            class="flex w-full items-center gap-3 px-3 py-2 text-start text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700">
                        <flux:avatar size="xs" :initials="$person->initials()" />
                        <span class="flex-1">{{ $person->name }}</span>
                        <flux:icon name="plus" variant="micro" class="text-zinc-400" />
                    </button>
                @endforeach
            </div>
        @endif
    </div>
    @if ($this->selectedPeople->isNotEmpty())
        <div class="flex flex-wrap gap-2">
            @foreach ($this->selectedPeople as $person)
                <span wire:key="sp-{{ $person->id }}" class="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-primary/10 py-0.5 ps-1 pe-2 text-sm text-primary">
                    <flux:avatar size="xs" :initials="$person->initials()" class="!size-5" />
                    {{ $person->name }}
                    <button type="button" wire:click="toggle('user:{{ $person->id }}')" aria-label="{{ __('Usuń :name', ['name' => $person->name]) }}">
                        <flux:icon name="x-mark" variant="micro" />
                    </button>
                </span>
            @endforeach
        </div>
    @endif
</div>

<flux:error name="audience" />
