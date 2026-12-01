<div class="pb-16">
    @php($sole = $this->soleSchool)
    @php($me = auth()->user())
    @php($pill = 'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-medium transition-colors')
    @php($pillOn = 'border-primary bg-primary text-primary-foreground')
    @php($pillOff = 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700')

    {{-- 1. One compact line: who we are, a few numbers, filters and the way in --}}
    <section class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mci-wrap flex flex-wrap items-center gap-x-6 gap-y-3 py-4">
            <div class="flex min-w-0 flex-1 items-center gap-3">
                @if ($sole)
                    <x-app.school-badge :school="$sole" class="!size-10 !text-xs" />
                @endif
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-semibold tracking-tight text-zinc-900 sm:text-xl dark:text-white">{{ $sole?->name ?? $appearance->schoolName() }}</h1>
                    <p class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-zinc-500 dark:text-zinc-400" data-public-summary>
                        @if ($sole?->city)
                            <span class="inline-flex items-center gap-1"><flux:icon name="map-pin" variant="micro" /> {{ $sole->city }}</span>
                        @endif
                        <span class="inline-flex items-center gap-1"><flux:icon name="megaphone" variant="micro" /> {{ __('Komunikaty') }}: <b class="font-semibold tabular-nums text-zinc-700 dark:text-zinc-200">{{ $this->summary['announcements'] }}</b></span>
                        <span class="inline-flex items-center gap-1"><flux:icon name="sun" variant="micro" /> {{ __('Dziś') }}: <b class="font-semibold tabular-nums text-zinc-700 dark:text-zinc-200">{{ $this->summary['today'] }}</b></span>
                        <span class="inline-flex items-center gap-1"><flux:icon name="calendar-days" variant="micro" /> {{ __('7 dni') }}: <b class="font-semibold tabular-nums text-zinc-700 dark:text-zinc-200">{{ $this->summary['week'] }}</b></span>
                        @unless ($sole)
                            <span class="inline-flex items-center gap-1"><flux:icon name="building-library" variant="micro" /> {{ __('Szkoły') }}: <b class="font-semibold tabular-nums text-zinc-700 dark:text-zinc-200">{{ $this->summary['schools'] }}</b></span>
                        @endunless
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <flux:modal.trigger name="filters">
                    <flux:button size="sm" variant="ghost" icon="adjustments-horizontal" data-filters-button>
                        {{ __('Filtry') }}
                        @if ($this->activeFilters())
                            <flux:badge size="sm" color="zinc" class="ms-1 tabular-nums">{{ $this->activeFilters() }}</flux:badge>
                        @endif
                    </flux:button>
                </flux:modal.trigger>
                @guest
                    @if ($invites)
                        <flux:modal.trigger name="join">
                            <flux:button size="sm" variant="ghost" icon="qr-code">{{ __('Dołącz') }}</flux:button>
                        </flux:modal.trigger>
                    @endif
                @endguest
            </div>
        </div>
    </section>

    {{-- 2. Filters, tucked away in a side panel --}}
    <flux:modal name="filters" variant="flyout" class="w-full max-w-sm space-y-6">
        <flux:heading size="lg">{{ __('Filtry') }}</flux:heading>

        @unless ($sole)
            <div class="space-y-2" data-filter="school">
                <flux:heading size="sm">{{ __('Szkoła') }}</flux:heading>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="setFilter('school', '')" class="{{ $pill }} {{ $school === '' ? $pillOn : $pillOff }}">{{ __('Wszystkie szkoły') }}</button>
                    @foreach ($this->schools as $s)
                        <button type="button" wire:click="setFilter('school', '{{ $s->slug }}')" class="{{ $pill }} {{ $school === $s->slug ? $pillOn : $pillOff }}">{{ $s->short_name }} <span class="text-xs tabular-nums opacity-60">{{ $s->upcoming_count }}</span></button>
                    @endforeach
                </div>
            </div>
        @endunless

        <div class="space-y-2" data-filter="category">
            <flux:heading size="sm">{{ __('Rodzaj wydarzenia') }}</flux:heading>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="setFilter('category', '')" class="{{ $pill }} {{ $category === '' ? $pillOn : $pillOff }}">{{ __('Każdy rodzaj') }}</button>
                @forelse ($this->categories as ['term' => $term, 'count' => $count])
                    <button type="button" wire:click="setFilter('category', '{{ $term->key }}')" class="{{ $pill }} {{ $category === $term->key ? $pillOn : $pillOff }}"><flux:icon :name="$term->icon()" variant="micro" /> {{ $term->label() }} <span class="text-xs tabular-nums opacity-60">{{ $count }}</span></button>
                @empty
                    <span class="text-sm text-zinc-500">{{ __('Brak wydarzeń w tym zakresie') }}</span>
                @endforelse
            </div>
        </div>

        <div class="space-y-2" data-filter="when">
            <flux:heading size="sm">{{ __('Kiedy') }}</flux:heading>
            <div class="flex flex-wrap gap-2">
                @foreach ($this->timeframes() as $key => $label)
                    <button type="button" wire:click="setFilter('when', '{{ $key }}')" class="{{ $pill }} {{ $when === $key ? $pillOn : $pillOff }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="flex gap-2">
            @if ($filtered)
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="resetFilters">{{ __('Wyczyść') }}</flux:button>
            @endif
            <flux:modal.close><flux:button size="sm" variant="primary" class="ms-auto">{{ __('Gotowe') }}</flux:button></flux:modal.close>
        </div>
    </flux:modal>

    <div class="mci-wrap mt-6 space-y-10" wire:loading.class="opacity-60" wire:target="setFilter,resetFilters">
        @php($card = 'rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-xs sm:p-6 dark:border-zinc-700/80 dark:bg-zinc-800/60')
        {{-- 3. Needs attention now: short messages, not plans --}}
        @php($key = $this->myAnnouncements->concat($this->announcements->filter(fn ($a) => $a->isPinned() || $a->priority !== \App\Enums\AnnouncementPriority::Normal || $a->published_at->isToday()))->unique('id')->take(4))
        @if ($key->isNotEmpty())
            <section class="space-y-2" aria-label="{{ __('Uwaga') }}" data-attention>
                @foreach ($key as $a)
                    <a href="{{ $this->myAnnouncements->contains('id', $a->id) ? route('communication.show', $a) : route('public.announcement', $a) }}" @class(['flex items-center gap-3 rounded-xl border px-4 py-3 text-sm shadow-xs transition hover:shadow-md',
                        'border-red-200 bg-red-50 text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100' => $a->priority === \App\Enums\AnnouncementPriority::Urgent,
                        'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100' => $a->priority !== \App\Enums\AnnouncementPriority::Urgent])>
                        <span class="flex shrink-0 items-center gap-1.5 text-xs font-bold uppercase tracking-wide"><flux:icon :name="$a->isPinned() ? 'bookmark' : ($a->priority === \App\Enums\AnnouncementPriority::Normal ? 'megaphone' : $a->priority->icon())" variant="mini" /> {{ __('Uwaga') }}</span>
                        <span class="min-w-0 flex-1 truncate font-medium">{{ $a->title }}@if ($a->relationLoaded('event') && $a->event)<span class="font-normal opacity-70"> · {{ $a->event->title }}</span>@endif</span>
                        <span class="shrink-0 text-xs opacity-70">{{ $a->published_at->isToday() ? $a->published_at->format('H:i') : $a->published_at->translatedFormat('j M') }}</span>
                    </a>
                @endforeach
            </section>
        @endif

        {{-- 4. What waits for me and the plan of the day; announcements, a small month and my projects beside --}}
        <div class="grid items-start gap-6 xl:grid-cols-12">
            <div class="min-w-0 space-y-6 xl:col-span-8">
            @if ($this->waiting->isNotEmpty())
                <section class="{{ $card }} min-w-0 !border-amber-200 dark:!border-amber-500/30" aria-labelledby="czeka-h" data-waiting>
                    <h2 id="czeka-h" class="mb-3 flex items-center gap-2 text-lg font-semibold text-zinc-900 dark:text-white">
                        <flux:icon name="hand-raised" variant="mini" class="text-amber-500" /> {{ __('Czeka na Ciebie') }}
                        <span class="rounded-full bg-amber-100 px-2 text-sm font-semibold text-amber-800 dark:bg-amber-500/20 dark:text-amber-200">{{ $this->waiting->count() }}</span>
                    </h2>
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->waiting as $w)
                            <li wire:key="w-{{ md5($w['url'].$w['title']) }}">
                                <a href="{{ $w['url'] }}" class="group flex items-start gap-3 py-2.5" data-waiting-item>
                                    <flux:icon :name="$w['icon']" variant="mini" @class(['mt-0.5 shrink-0', 'text-red-500' => $w['late'], 'text-amber-500' => ! $w['late']]) />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-medium text-zinc-900 group-hover:text-primary dark:text-white">{{ $w['title'] }}</span>
                                        <span class="block truncate text-xs text-zinc-500"><b class="font-semibold">{{ $w['kind'] }}</b> · {{ $w['meta'] }}</span>
                                    </span>
                                    @if ($w['late'])
                                        <span class="shrink-0 rounded-full bg-red-500/10 px-2 py-px text-[0.6875rem] font-semibold uppercase tracking-wide text-red-600 dark:text-red-300">{{ __('Po terminie') }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            <section id="dzis" class="{{ $card }} scroll-mt-20 min-w-0" aria-labelledby="dzis-h" data-public-agenda>
                <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <h2 id="dzis-h" class="flex items-center gap-2 text-xl font-semibold text-zinc-900 dark:text-white"><flux:icon name="sun" variant="mini" class="text-amber-500" /> {{ __('Plan dnia') }}</h2>
                    <span class="text-sm text-zinc-500 first-letter:uppercase">{{ now()->translatedFormat('l, j F') }}</span>
                    @if ($this->mySchool)
                        <div class="ms-auto inline-flex rounded-full border border-zinc-200 bg-zinc-50 p-0.5 text-sm dark:border-zinc-700 dark:bg-zinc-800" role="group" aria-label="{{ __('Widok') }}" data-view-switch>
                            @foreach (['personal' => [__('Moje'), 'user'], 'school' => [__('Szkoła'), 'building-library']] as $m => [$label, $icon])
                                <button type="button" wire:click="setView('{{ $m }}')" aria-pressed="{{ $this->mode === $m ? 'true' : 'false' }}"
                                    @class(['inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-medium transition-colors',
                                            'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' => $this->mode === $m,
                                            'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $this->mode !== $m])>
                                    <flux:icon :name="$icon" variant="micro" /> {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div wire:loading.class="opacity-50" wire:target="setView"><x-calendar.agenda :items="$this->today" :navigate="false" :task-actions="(bool) $this->mySchool" :postponable="$this->postponable" :empty="$this->mySchool ? ($this->mode === 'personal' ? __('Na dziś nic nie masz w planie.') : __('Dziś w szkole nic nie zaplanowano.')) : __('Dziś brak wydarzeń publicznych.')" /></div>
            </section>

            </div>

            <div class="min-w-0 space-y-6 xl:col-span-4">
            @if ($this->announcements->isNotEmpty())
                <section id="komunikaty" class="{{ $card }} scroll-mt-20 min-w-0" aria-labelledby="komunikaty-h" data-home-announcements>
                    <h2 id="komunikaty-h" class="mb-2 flex items-center gap-2 text-lg font-semibold text-zinc-900 dark:text-white"><flux:icon name="megaphone" variant="mini" class="text-zinc-500" /> {{ $focus ? __('Komunikaty: :school', ['school' => $focus->short_name]) : __('Komunikaty') }}</h2>
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->announcements->take(4) as $a)
                            <li wire:key="a-{{ $a->id }}">
                                <a href="{{ route('public.announcement', $a) }}" class="group block py-2.5" data-announcement>
                                    <span class="flex items-center gap-2 text-xs text-zinc-500">
                                        @if ($a->isPinned())<flux:icon name="bookmark" variant="micro" class="text-primary" />@endif
                                        @unless ($sole)<span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $a->school->short_name }}</span> ·@endunless
                                        <span>{{ $a->published_at->translatedFormat('j M') }}</span>
                                        @if ($a->priority !== \App\Enums\AnnouncementPriority::Normal)
                                            <flux:badge size="sm" :color="$a->priority->color()" class="ms-auto">{{ $a->priority->label() }}</flux:badge>
                                        @endif
                                    </span>
                                    <span class="mt-0.5 line-clamp-2 block font-medium text-zinc-900 group-hover:text-primary dark:text-white">{{ $a->title }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            <section id="kalendarz" class="{{ $card }} scroll-mt-20 min-w-0" aria-label="{{ __('Kalendarz') }}" data-public-calendar>
                <x-calendar.month :month="$currentMonth" :days="$this->monthDays" :navigate="false" compact dots>
                    <x-slot:actions>
                        <span class="text-xs text-zinc-500">{{ $this->mySchool ? ($this->mode === 'personal' ? __('Twoje sprawy') : __('Cała szkoła')) : __('Wydarzenia publiczne') }}</span>
                    </x-slot:actions>
                </x-calendar.month>
            </section>
            @if ($this->myProjects->isNotEmpty())
                <section class="{{ $card }} min-w-0" aria-labelledby="moje-projekty-h" data-my-projects>
                    <h2 id="moje-projekty-h" class="mb-2 flex items-center gap-2 text-lg font-semibold text-zinc-900 dark:text-white"><flux:icon name="rectangle-stack" variant="mini" class="text-violet-500" /> {{ __('Moje projekty') }}</h2>
                    <ul class="space-y-3">
                        @foreach ($this->myProjects as $project)
                            @php($pct = $project->progress()['percent'])
                            @php($next = $project->milestones->whereNull('completed_at')->whereNotNull('due_at')->sortBy('due_at')->first())
                            <li wire:key="mp-{{ $project->id }}">
                                <a href="{{ route('projects.show', $project) }}" class="group block" data-my-project>
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="truncate font-medium text-zinc-900 group-hover:text-primary dark:text-white">{{ $project->name }}</span>
                                        <span class="shrink-0 text-xs tabular-nums text-zinc-500">{{ $pct }}%</span>
                                    </span>
                                    <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><span class="block h-full rounded-full bg-violet-500" style="width: {{ $pct }}%"></span></span>
                                    @if ($next)
                                        <span class="mt-1 block truncate text-xs text-zinc-500">{{ __('Następny: :title, :date', ['title' => $next->title, 'date' => $next->due_at->translatedFormat('j M')]) }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            </div>
        </div>

        {{-- 6. Public projects stretched over time --}}
        @if ($this->timeline->isNotEmpty())
            <section id="projekty" class="{{ $card }} scroll-mt-20" aria-labelledby="projekty-h" data-public-timeline>
                <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <h2 id="projekty-h" class="flex items-center gap-2 text-lg font-semibold text-zinc-900 dark:text-white"><flux:icon name="rectangle-stack" variant="mini" class="text-violet-500" /> {{ __('Projekty w czasie') }}</h2>
                    <span class="text-sm text-zinc-500">{{ $this->window['from']->translatedFormat('j M') }} – {{ $this->window['to']->translatedFormat('j M Y') }}</span>
                </div>
                <x-calendar.timeline :projects="$this->timeline" :from="$this->window['from']" :to="$this->window['to']" :links="false" />
            </section>
        @endif

        {{-- 7. Public events: the featured one (two columns wide), then the rest --}}
        <section id="wydarzenia" class="scroll-mt-20 space-y-3" aria-labelledby="wydarzenia-h">
            <h2 id="wydarzenia-h" class="flex items-center gap-2 text-lg font-semibold text-zinc-900 dark:text-white"><flux:icon name="calendar-days" variant="mini" class="text-zinc-500" /> {{ __('Wydarzenia') }}
                <span class="ms-auto text-sm font-normal text-zinc-500">{{ trans_choice('{0} brak wydarzeń|{1} :count wydarzenie|[2,4] :count wydarzenia|[5,*] :count wydarzeń', $list->count() + ($hasMore ? 1 : 0), ['count' => $hasMore ? $list->count().'+' : $list->count()]) }}</span></h2>
            @if ($list->isNotEmpty())
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                    <x-public.event-tile :event="$list->first()" featured class="sm:col-span-2" wire:key="f-{{ $list->first()->id }}" />
                    @foreach ($list->slice(1) as $event)
                        <x-public.event-tile :event="$event" wire:key="e-{{ $event->id }}" />
                    @endforeach
                </div>
            @else
                <div class="flex min-h-40 flex-col items-center justify-center gap-2 rounded-mci border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-800/50">
                    <flux:icon name="calendar" class="size-8 text-zinc-400" />
                    <p class="font-medium text-zinc-900 dark:text-white">{{ __('Brak wydarzeń dla tych filtrów') }}</p>
                    <p class="text-sm text-zinc-500">{{ __('Spróbuj innej szkoły, rodzaju lub terminu.') }}</p>
                    @if ($filtered)
                        <flux:button size="sm" class="mt-2" wire:click="resetFilters">{{ __('Pokaż wszystko') }}</flux:button>
                    @endif
                </div>
            @endif

            @if ($hasMore)
                <div class="flex justify-center pt-2">
                    <flux:button wire:click="loadMore" icon="chevron-down">{{ __('Pokaż więcej wydarzeń') }}</flux:button>
                </div>
            @endif
        </section>

        {{-- 8. Educational offer: a light block, only when the school has it switched on --}}
        @if ($focus && $this->offers->isNotEmpty())
            <aside class="flex flex-col gap-3 rounded-mci border border-zinc-200 bg-zinc-100/60 px-5 py-4 sm:flex-row sm:items-center dark:border-zinc-700 dark:bg-zinc-800/40" data-offer-block aria-label="{{ __('Oferta edukacyjna') }}">
                <span class="flex shrink-0 items-center gap-2 text-sm font-medium text-zinc-700 dark:text-zinc-200"><flux:icon name="academic-cap" variant="mini" class="text-zinc-500" /> {{ __('Oferta edukacyjna') }}</span>
                <div class="flex min-w-0 flex-1 flex-wrap gap-1.5">
                    @foreach ($this->offers as $o)
                        <span class="rounded-full border border-zinc-200 bg-white px-2.5 py-0.5 text-sm text-zinc-700 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200">{{ $o->name }}</span>
                    @endforeach
                </div>
                <a href="{{ route('public.school', $focus->slug) }}" class="inline-flex shrink-0 items-center gap-1 text-sm text-zinc-600 hover:text-primary dark:text-zinc-300">{{ __('Strona szkoły') }} <flux:icon name="arrow-right" variant="micro" /></a>
            </aside>
        @endif
    </div>

    {{-- 9. School directory (not needed when there is only one school) --}}
    @unless ($sole)
        <section id="szkoly" class="mci-wrap mt-14 scroll-mt-20 space-y-5">
            <div>
                <h2 class="text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ __('Szkoły') }}</h2>
                <p class="text-zinc-500">{{ __('Kliknij szkołę, aby zobaczyć jej komunikaty, wydarzenia i kalendarz.') }}</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                @foreach ($this->schools as $s)
                    <button type="button" wire:click="openSchool('{{ $s->slug }}')" wire:key="s-{{ $s->id }}" data-school="{{ $s->slug }}"
                        class="mci-fade-up group flex h-full flex-col gap-4 rounded-mci border border-zinc-200 bg-white p-5 text-start transition duration-200 hover:-translate-y-0.5 hover:border-zinc-300 hover:shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary dark:border-zinc-700 dark:bg-zinc-800/70">
                        <div class="flex items-center gap-3">
                            <x-app.school-badge :school="$s" />
                            <div class="min-w-0">
                                <div class="line-clamp-2 font-semibold text-zinc-900 group-hover:text-primary dark:text-white">{{ $s->name }}</div>
                                @if ($s->city)
                                    <div class="flex items-center gap-1 text-sm text-zinc-500"><flux:icon name="map-pin" variant="micro" /> {{ $s->city }}</div>
                                @endif
                            </div>
                        </div>
                        <p class="line-clamp-2 min-h-10 text-sm text-zinc-600 dark:text-zinc-300">{{ $s->tagline }}</p>
                        <div class="mt-auto flex items-center gap-4 border-t border-zinc-100 pt-3 text-sm text-zinc-500 dark:border-zinc-700/60">
                            <span class="inline-flex items-center gap-1"><flux:icon name="calendar" variant="micro" /> {{ trans_choice(':count wydarzenie|:count wydarzenia|:count wydarzeń', $s->upcoming_count) }}</span>
                            @if (app(\App\Support\Features::class)->enabled(\App\Enums\Feature::PublicOffers, $s) && $s->offers_count)
                                <span class="inline-flex items-center gap-1"><flux:icon name="academic-cap" variant="micro" /> {{ trans_choice(':count kierunek|:count kierunki|:count kierunków', $s->offers_count) }}</span>
                            @endif
                            <flux:icon name="arrow-right" variant="micro" class="ms-auto text-zinc-400 transition group-hover:translate-x-0.5 group-hover:text-primary" />
                        </div>
                    </button>
                @endforeach
            </div>
        </section>
    @endunless

    {{-- School preview drawer --}}
    <flux:modal name="school-preview" variant="flyout" class="w-full max-w-md">
        @if ($p = $this->previewSchool)
            @php($ps = $p['school'])
            <div class="space-y-6" wire:key="preview-{{ $ps->id }}">
                <div class="flex items-center gap-3 pe-8">
                    <x-app.school-badge :school="$ps" />
                    <div class="min-w-0">
                        <flux:heading size="lg">{{ $ps->name }}</flux:heading>
                        @if ($ps->city)
                            <flux:text size="sm">{{ $ps->city }}</flux:text>
                        @endif
                    </div>
                </div>
                @if ($ps->tagline)
                    <flux:text>{{ $ps->tagline }}</flux:text>
                @endif

                @if ($ps->address || $ps->phone || $ps->public_email || $ps->website)
                    <dl class="space-y-1.5 text-sm text-zinc-600 dark:text-zinc-300">
                        @if ($ps->address)<div class="flex gap-2"><flux:icon name="map-pin" variant="micro" class="mt-0.5 shrink-0 text-zinc-400" /> {{ $ps->address }}</div>@endif
                        @if ($ps->phone)<div class="flex gap-2"><flux:icon name="phone" variant="micro" class="mt-0.5 shrink-0 text-zinc-400" /> <a href="tel:{{ preg_replace('/[^0-9+]/', '', $ps->phone) }}" class="hover:underline">{{ $ps->phone }}</a></div>@endif
                        @if ($ps->public_email)<div class="flex gap-2"><flux:icon name="envelope" variant="micro" class="mt-0.5 shrink-0 text-zinc-400" /> <a href="mailto:{{ $ps->public_email }}" class="hover:underline">{{ $ps->public_email }}</a></div>@endif
                    </dl>
                @endif

                <div class="space-y-2">
                    <flux:heading size="sm">{{ __('Najbliższe wydarzenia') }}</flux:heading>
                    @forelse ($p['events'] as $e)
                        <a href="{{ route('public.event', $e) }}" class="group flex items-center gap-3 rounded-mci p-1.5 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                            <x-public.date-badge :date="$e->starts_at" class="!w-12 !py-1" />
                            <div class="min-w-0">
                                <div class="truncate font-medium text-zinc-900 group-hover:text-primary dark:text-white">{{ $e->title }}</div>
                                <div class="flex items-center gap-1 text-xs text-zinc-500"><flux:icon :name="$e->category->icon()" variant="micro" /> {{ $e->category->label() }}</div>
                            </div>
                        </a>
                    @empty
                        <flux:text size="sm">{{ __('Brak zaplanowanych wydarzeń publicznych.') }}</flux:text>
                    @endforelse
                </div>

                @if ($p['offers']->isNotEmpty())
                    <div class="space-y-2">
                        <flux:heading size="sm">{{ __('Oferta edukacyjna') }}</flux:heading>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($p['offers'] as $o)
                                <span class="inline-flex items-center gap-1 rounded-full border border-zinc-200 px-2.5 py-0.5 text-sm text-zinc-700 dark:border-zinc-700 dark:text-zinc-200">{{ $o->name }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="grid gap-2">
                    <flux:button :href="route('public.school', $ps->slug)" variant="primary" icon="arrow-top-right-on-square">{{ __('Strona szkoły') }}</flux:button>
                    <div class="grid grid-cols-2 gap-2">
                        <flux:button wire:click="setFilter('school', '{{ $ps->slug }}')" x-on:click="$flux.modal('school-preview').close(); document.getElementById('komunikaty').scrollIntoView({ behavior: 'smooth' })" icon="funnel">{{ __('Wydarzenia szkoły') }}</flux:button>
                        @if ($p['ics'])
                            <flux:button :href="route('public.school.ics', $ps->slug)" icon="calendar-days">{{ __('Kalendarz iCal') }}</flux:button>
                        @endif
                    </div>
                    @if ($ps->website)
                        <flux:button :href="$ps->website" target="_blank" rel="noopener" variant="ghost" icon="globe-alt">{{ __('Strona internetowa') }}</flux:button>
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Join with an invite code --}}
    @guest
        <flux:modal name="join" class="w-full max-w-md">
            <form wire:submit="joinWithCode" class="space-y-4">
                <flux:heading size="lg">{{ __('Dołącz do szkoły') }}</flux:heading>
                <flux:text>{{ __('Wklej kod z plakatu lub e-maila. Możesz też zeskanować kod QR z plakatu aparatem telefonu.') }}</flux:text>
                <flux:input wire:model="code" :placeholder="__('Kod zaproszenia')" autocomplete="off" />
                <flux:error name="code" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Anuluj') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" icon-trailing="arrow-right">{{ __('Dalej') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endguest
</div>
