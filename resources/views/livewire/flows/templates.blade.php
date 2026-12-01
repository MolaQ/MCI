<div class="space-y-6">
    <div class="flex flex-wrap items-center gap-2">
        <flux:button :href="route('flows.index')" wire:navigate variant="ghost" size="sm" icon="arrow-left">{{ __('Obiegi dokumentów') }}</flux:button>
    </div>
    <x-ui.page-header :title="__('Szablony obiegów')" :subtitle="__('Każdy może przygotować szablon. Twoje są na górze; udostępnione widzi cała szkoła.')">
        <x-slot:actions>
            <flux:button :href="route('flows.guide')" wire:navigate variant="ghost" icon="sparkles">{{ __('Przykładowe szablony') }}</flux:button>
            <flux:button wire:click="newTemplate" variant="primary" icon="plus" data-new-template>{{ __('Nowy szablon') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-3 md:grid-cols-2">
        @forelse ($this->templates as $t)
            @php($mine = $t->created_by === auth()->id())
            <flux:card class="space-y-3" wire:key="t-{{ $t->id }}" data-template-row="{{ $mine ? 'mine' : 'shared' }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading>{{ $t->name }}</flux:heading>
                            @if ($mine)
                                <flux:badge size="sm" color="amber" icon="star">{{ __('Mój') }}</flux:badge>
                                @unless ($t->is_shared)<flux:badge size="sm" icon="lock-closed">{{ __('tylko dla mnie') }}</flux:badge>@endunless
                            @else
                                <span class="text-xs text-zinc-500">{{ $t->creator?->name }}</span>
                            @endif
                        </div>
                        @if ($t->description)
                            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $t->description }}</p>
                        @endif
                    </div>
                </div>
                <ol class="space-y-1 text-sm">
                    @foreach (collect($t->steps)->groupBy('stage')->sortKeys() as $stage => $steps)
                        <li class="flex gap-2"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">{{ $stage }}</span>
                            <span class="text-zinc-700 dark:text-zinc-300">{{ $steps->pluck('name')->join(' ∥ ') }}</span></li>
                    @endforeach
                </ol>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" variant="primary" icon="play" :href="route('flows.create', ['szablon' => $t->id])" wire:navigate>{{ __('Użyj') }}</flux:button>
                    @if ($mine)
                        <flux:button size="sm" icon="pencil-square" :href="route('flows.templates.edit', $t)" wire:navigate>{{ __('Edytuj') }}</flux:button>
                    @endif
                </div>
            </flux:card>
        @empty
            <flux:card class="md:col-span-2">
                <x-ui.empty-state icon="square-2-stack" :title="__('Brak szablonów')" :description="__('Dodaj przykładowy szablon z przewodnika albo zapisz układ kroków przy zakładaniu obiegu.')" />
            </flux:card>
        @endforelse
    </div>
</div>
