<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-center gap-2">
        <flux:button :href="route($editing ? 'flows.templates' : 'flows.index')" wire:navigate variant="ghost" size="sm" icon="arrow-left">
            {{ $editing ? __('Szablony') : __('Obiegi dokumentów') }}
        </flux:button>
        <flux:button :href="route('flows.guide')" wire:navigate variant="ghost" size="sm" icon="question-mark-circle" class="ms-auto">{{ __('Jak to działa?') }}</flux:button>
    </div>

    <x-ui.page-header :title="$editing ? __('Szablon obiegu') : __('Nowy obieg dokumentów')"
        :subtitle="__('Każdy krok to zadanie dla osoby, grupy lub roli. Kroki w tym samym etapie idą równolegle, następny etap rusza, gdy poprzedni się skończy.')" />

    <form wire:submit="save" class="space-y-6">
        @unless ($editing)
            @if ($this->templates->isNotEmpty())
                <flux:card class="space-y-3" data-flow-templates>
                    <div class="flex items-center justify-between gap-2">
                        <flux:heading size="sm">{{ __('Zacznij od szablonu') }}</flux:heading>
                        @if ($templateId !== '')
                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="clearTemplate">{{ __('Bez szablonu') }}</flux:button>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($this->templates as $t)
                            <x-ui.pill wire:click="useTemplate({{ $t->id }})" :active="$templateId === (string) $t->id" wire:key="tpl-{{ $t->id }}">
                                @if ($t->created_by === auth()->id())
                                    <flux:icon name="star" variant="micro" class="text-amber-500" />
                                @endif
                                {{ $t->name }}
                                <span class="text-xs opacity-60">{{ trans_choice(':count etap|:count etapy|:count etapów', $t->stageCount()) }}</span>
                            </x-ui.pill>
                        @endforeach
                    </div>
                </flux:card>
            @endif
        @endunless

        <flux:card class="space-y-4">
            @if ($editing)
                <flux:input wire:model="templateName" :label="__('Nazwa szablonu')" required maxlength="150" />
                <flux:checkbox wire:model="templateShared" :label="__('Udostępnij wszystkim w szkole')" :description="__('Inni zobaczą szablon na liście i mogą z niego skorzystać. Zmieniać może tylko autor.')" />
            @else
                <flux:input wire:model="title" :label="__('Tytuł obiegu')" :placeholder="__('np. Opinia do poradni — uczeń klasy 2b')" required maxlength="200" data-flow-title />
                @if ($this->event)
                    <div class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300" data-flow-event>
                        <flux:icon name="calendar-days" variant="mini" class="text-primary" />
                        {{ __('Plan przygotowań wydarzenia') }}:
                        <a href="{{ route('events.show', $this->event) }}" wire:navigate class="font-medium underline">{{ $this->event->title }}</a>
                    </div>
                @endif
            @endif
            <flux:textarea wire:model="description" :label="__('Opis (opcjonalnie)')" rows="2" maxlength="2000" />
        </flux:card>

        <div class="space-y-4" data-flow-steps>
            @foreach ($stages as $stage => $rows)
                <section class="space-y-3 rounded-mci border border-zinc-200 p-4 dark:border-zinc-700" wire:key="stage-{{ $stage }}">
                    <div class="flex items-center gap-2">
                        <span class="flex size-7 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground">{{ $stage }}</span>
                        <flux:heading size="sm">{{ __('Etap :n', ['n' => $stage]) }}</flux:heading>
                        @if ($rows->count() > 1)
                            <flux:badge size="sm" color="sky">{{ __('równolegle: :n kroki', ['n' => $rows->count()]) }}</flux:badge>
                        @endif
                    </div>
                    @foreach ($rows as $row)
                        @php($i = $row['i'])
                        <div class="space-y-3 rounded-mci bg-zinc-50 p-3 dark:bg-zinc-800/60" wire:key="step-{{ $i }}" data-flow-step>
                            <div class="grid gap-3 sm:grid-cols-12">
                                <div class="sm:col-span-5">
                                    <flux:input wire:model="steps.{{ $i }}.name" :label="__('Krok')" :placeholder="__('np. Wychowawca przygotowuje pismo')" maxlength="150" />
                                    <flux:error name="steps.{{ $i }}.name" />
                                </div>
                                <div class="sm:col-span-4">
                                    <flux:select wire:model="steps.{{ $i }}.assignee" :label="__('Kto wykonuje')">
                                        <option value="">{{ __('— wybierz —') }}</option>
                                        @foreach ($this->assigneeOptions as $group => $options)
                                            <optgroup label="{{ $group }}">
                                                @foreach ($options as $key => $label)
                                                    <option value="{{ $key }}">{{ $label }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </flux:select>
                                    <flux:error name="steps.{{ $i }}.assignee" />
                                </div>
                                <div class="grid grid-cols-2 gap-3 sm:col-span-3">
                                    <flux:input type="number" min="1" max="50" wire:model.live.blur="steps.{{ $i }}.stage" :label="__('Etap')" />
                                    <flux:input type="number" min="0" max="365" wire:model="steps.{{ $i }}.due_days" :label="__('Dni')" :placeholder="__('—')" />
                                </div>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <flux:textarea wire:model="steps.{{ $i }}.checklist" rows="2" :label="__('Do odhaczenia (każda linia osobno)')" :placeholder="__('np. Wychowawca zwrócił pismo')" />
                                <flux:textarea wire:model="steps.{{ $i }}.instructions" rows="2" :label="__('Wskazówki')" />
                            </div>
                            <div class="flex justify-end">
                                <flux:button size="xs" variant="ghost" icon="trash" wire:click="removeStep({{ $i }})">{{ __('Usuń krok') }}</flux:button>
                            </div>
                        </div>
                    @endforeach
                </section>
            @endforeach
            <flux:error name="steps" />
            <div class="flex flex-wrap gap-2">
                <flux:button icon="plus" wire:click="addStep(false)" data-add-stage>{{ __('Następny etap') }}</flux:button>
                <flux:button icon="arrows-right-left" variant="ghost" wire:click="addStep(true)" data-add-parallel>{{ __('Krok równoległy w ostatnim etapie') }}</flux:button>
            </div>
        </div>

        @unless ($editing)
            <flux:card class="space-y-3">
                <flux:checkbox wire:model.live="saveAsTemplate" :label="__('Zapisz też jako szablon')" :description="__('Następnym razem wybierzesz ten układ kroków jednym kliknięciem.')" />
                @if ($saveAsTemplate)
                    <div class="grid gap-3 sm:grid-cols-2">
                        <flux:input wire:model="templateName" :label="__('Nazwa szablonu')" maxlength="150" />
                        <flux:checkbox wire:model="templateShared" :label="__('Udostępnij wszystkim w szkole')" class="sm:mt-7" />
                    </div>
                @endif
            </flux:card>
        @endunless

        <div class="flex flex-wrap items-center justify-between gap-3">
            @if ($editing)
                <flux:button variant="ghost" icon="trash" wire:click="deleteTemplate" wire:confirm="{{ __('Usunąć ten szablon? Obiegi już uruchomione zostają.') }}">{{ __('Usuń szablon') }}</flux:button>
            @else
                <span class="text-sm text-zinc-500">{{ __('Ty prowadzisz obieg: widzisz każdy etap, dodajesz kroki i możesz go zatrzymać.') }}</span>
            @endif
            <flux:button type="submit" variant="primary" icon="{{ $editing ? 'check' : 'play' }}" data-flow-save>{{ $editing ? __('Zapisz szablon') : __('Uruchom obieg') }}</flux:button>
        </div>
    </form>
</div>
