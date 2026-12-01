<div class="space-y-6">
    <div class="flex items-center justify-between gap-2">
        <flux:button :href="route('events.index')" wire:navigate variant="ghost" size="sm" icon="arrow-left">{{ __('Wydarzenia') }}</flux:button>
        <div class="flex gap-2">
            @if ($event->isPublic())
                <flux:button :href="route('public.event', $event)" size="sm" variant="ghost" icon="globe-alt">{{ __('Wersja publiczna') }}</flux:button>
            @endif
            @if (app(\App\Support\Features::class)->enabled(\App\Enums\Feature::Announcements) && auth()->user()->can('create', \App\Models\Announcement::class))
                <flux:button :href="route('communication.create', ['wydarzenie' => $event->id])" wire:navigate size="sm" variant="ghost" icon="megaphone">{{ __('Komunikat o tym') }}</flux:button>
            @endif
            @if ($canPlan)
                <flux:button :href="route('flows.create', ['wydarzenie' => $event->id])" wire:navigate size="sm" variant="ghost" icon="document-duplicate" data-event-plan-button>{{ __('Plan przygotowań') }}</flux:button>
            @endif
            @can('update', $event)
                <flux:button :href="route('events.edit', $event)" wire:navigate size="sm" icon="pencil-square">{{ __('Edytuj') }}</flux:button>
            @endcan
        </div>
    </div>

    <flux:card class="space-y-5">
        <div class="flex flex-wrap items-center gap-2 text-sm text-zinc-500">
            <flux:badge size="sm" :icon="$event->category->icon()">{{ $event->category->label() }}</flux:badge>
            <flux:badge size="sm" :icon="$event->visibility->icon()">{{ $event->visibility->label() }}</flux:badge>
            @if ($event->status === 'cancelled')
                <flux:badge size="sm" color="red">{{ __('Odwołane') }}</flux:badge>
            @endif
        </div>
        @if ($event->cover)
            <img src="{{ $event->cover->url() }}" alt="" width="{{ $event->cover->width }}" height="{{ $event->cover->height }}" class="aspect-video max-h-[28rem] w-full rounded-mci object-cover" />
        @endif
        <flux:heading size="xl" level="1">{{ $event->title }}</flux:heading>
        <div class="grid gap-3 text-sm sm:grid-cols-2">
            <div class="flex items-center gap-2"><flux:icon name="calendar" variant="mini" class="text-zinc-400" /> {{ $event->timeLabel() }}</div>
            @if ($event->location)
                <div class="flex items-center gap-2"><flux:icon name="map-pin" variant="mini" class="text-zinc-400" /> {{ $event->location }}</div>
            @endif
            <div class="flex items-center gap-2"><x-app.school-badge :school="$event->school" size="sm" /> {{ $event->school->name }}</div>
            @if ($event->owner)
                <div class="flex items-center gap-2"><flux:icon name="user" variant="mini" class="text-zinc-400" /> {{ $event->owner->name }}</div>
            @endif
        </div>
        @if ($event->description)
            <div class="max-w-4xl whitespace-pre-line text-zinc-700 dark:text-zinc-200">{{ $event->description }}</div>
        @endif
        @if ($event->isPublic() && $event->public_description)
            <div class="rounded-mci bg-zinc-50 p-4 text-sm dark:bg-zinc-800">
                <div class="mb-1 flex items-center gap-1 font-medium text-zinc-500"><flux:icon name="globe-alt" variant="micro" /> {{ __('Opis publiczny') }}</div>
                <div class="whitespace-pre-line">{{ $event->public_description }}</div>
            </div>
        @endif
        <div class="grid gap-4 border-t border-zinc-100 pt-4 text-sm sm:grid-cols-2 dark:border-zinc-800" data-event-for>
            <div class="space-y-1.5">
                <div class="flex items-center gap-1.5 font-medium text-zinc-500"><flux:icon name="users" variant="micro" /> {{ __('Dla kogo') }}</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($audienceLabels as $label)
                        <flux:badge size="sm">{{ $label }}</flux:badge>
                    @endforeach
                </div>
            </div>
            @if ($event->organizers->isNotEmpty())
                <div class="space-y-1.5">
                    <div class="flex items-center gap-1.5 font-medium text-zinc-500"><flux:icon name="user-group" variant="micro" /> {{ __('Organizatorzy') }}</div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($event->organizers as $person)
                            <flux:badge size="sm" color="sky">{{ $person->name }}</flux:badge>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
        @if ($announcements->isNotEmpty())
            <div class="space-y-2" data-event-announcements>
                <div class="flex items-center gap-1.5 text-sm font-medium text-zinc-500"><flux:icon name="megaphone" variant="micro" /> {{ __('Komunikaty o tym wydarzeniu') }}</div>
                @foreach ($announcements as $a)
                    <a href="{{ route('communication.show', $a) }}" wire:navigate class="flex items-center gap-3 rounded-mci border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 hover:border-amber-300 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                        <flux:icon :name="$a->priority->icon()" variant="mini" class="shrink-0" />
                        <span class="min-w-0 flex-1 truncate font-medium">{{ $a->title }}</span>
                        <span class="shrink-0 text-xs opacity-70">{{ $a->published_at->translatedFormat('j M, H:i') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
        @if ($flows->isNotEmpty())
            <div class="space-y-2" data-event-flows>
                <div class="flex items-center gap-1.5 text-sm font-medium text-zinc-500"><flux:icon name="document-duplicate" variant="micro" /> {{ __('Plan przygotowań') }}</div>
                @foreach ($flows as $flow)
                    @php($p = $flow->progress())
                    <a href="{{ route('flows.show', $flow) }}" wire:navigate class="flex items-center gap-3 rounded-mci border border-zinc-200 px-3 py-2 text-sm hover:border-zinc-300 dark:border-zinc-700">
                        <span class="min-w-0 flex-1 truncate font-medium">{{ $flow->title }}</span>
                        <flux:badge size="sm" :color="$flow->statusColor()">{{ $flow->statusLabel() }}</flux:badge>
                        <span class="shrink-0 text-xs tabular-nums text-zinc-500">{{ $p['done'] }}/{{ $p['total'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
        <flux:button :href="route('public.event.ics', $event)" size="sm" variant="ghost" icon="calendar-days" class="{{ $event->isPublic() ? '' : 'hidden' }}">{{ __('Dodaj do kalendarza (.ics)') }}</flux:button>
    </flux:card>
</div>
