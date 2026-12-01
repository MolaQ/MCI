<div class="space-y-6" wire:poll.60s.visible>
    <div class="flex flex-wrap items-center gap-2">
        <flux:button :href="route('flows.index')" wire:navigate variant="ghost" size="sm" icon="arrow-left">{{ __('Obiegi dokumentów') }}</flux:button>
    </div>

    <x-ui.page-header :title="$flow->title">
        <x-slot:actions>
            <flux:badge :color="$flow->statusColor()" data-flow-status>{{ $flow->statusLabel() }}</flux:badge>
            @if ($isOwner && $flow->isOpen())
                <flux:modal.trigger name="add-step">
                    <flux:button icon="plus" size="sm" data-flow-add-step>{{ __('Dodaj krok') }}</flux:button>
                </flux:modal.trigger>
                <flux:button size="sm" variant="ghost" icon="stop-circle" wire:click="cancelFlow" wire:confirm="{{ __('Zatrzymać obieg? Otwarte zadania zostaną anulowane.') }}">{{ __('Zatrzymaj') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300">
        <span class="inline-flex items-center gap-1"><flux:icon name="flag" variant="mini" class="text-zinc-400" /> {{ __('Prowadzi: :name', ['name' => $flow->owner?->name ?? '—']) }}</span>
        <span>{{ __('Rozpoczęty :date', ['date' => $flow->created_at->translatedFormat('j M Y')]) }}</span>
        @if ($flow->completed_at)
            <span>{{ $flow->status === 'completed' ? __('Zakończony :date', ['date' => $flow->completed_at->translatedFormat('j M Y')]) : __('Zatrzymany :date', ['date' => $flow->completed_at->translatedFormat('j M Y')]) }}</span>
        @endif
        @if ($flow->event)
            <a href="{{ route('events.show', $flow->event) }}" wire:navigate class="inline-flex items-center gap-1 underline"><flux:icon name="calendar-days" variant="mini" /> {{ $flow->event->title }}</a>
        @endif
        <span class="inline-flex items-center gap-1"><flux:icon name="lock-closed" variant="mini" class="text-zinc-400" /> {{ __('Widzą tylko prowadzący i wykonawcy kroków') }}</span>
    </div>
    @if ($flow->description)
        <p class="max-w-3xl whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $flow->description }}</p>
    @endif

    <div class="flex items-center gap-3">
        <div class="h-2 max-w-md flex-1 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
            <div class="h-full rounded-full bg-primary" style="width: {{ $progress['total'] ? round($progress['done'] / $progress['total'] * 100) : 0 }}%"></div>
        </div>
        <span class="text-sm tabular-nums text-zinc-600 dark:text-zinc-300" data-flow-progress>{{ __(':done z :total kroków', ['done' => $progress['done'], 'total' => $progress['total']]) }}</span>
    </div>

    @if ($this->myActiveSteps->isNotEmpty() && $flow->isOpen())
        <div class="space-y-2 rounded-mci border border-amber-200 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/10" data-flow-my-step>
            @foreach ($this->myActiveSteps as $step)
                <div class="flex flex-wrap items-center justify-between gap-3" wire:key="my-{{ $step->id }}">
                    <div class="text-sm text-amber-900 dark:text-amber-100">
                        <span class="font-semibold">{{ __('Teraz Twój krok:') }}</span> {{ $step->name }}
                        @if ($step->dueAt())
                            <span class="opacity-75">· {{ __('do :date', ['date' => $step->dueAt()->translatedFormat('j M')]) }}</span>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        @if ($step->task_id)
                            <flux:button size="sm" :href="route('tasks.show', $step->task_id)" wire:navigate icon="check-circle">{{ __('Zadanie i lista') }}</flux:button>
                        @endif
                        <flux:button size="sm" variant="primary" icon="check" wire:click="completeStep({{ $step->id }})" data-flow-complete>{{ __('Zrobione') }}</flux:button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="space-y-3 lg:col-span-3" data-flow-timeline>
            <flux:heading size="lg">{{ __('Etapy') }}</flux:heading>
            <ol class="relative space-y-4 border-s border-zinc-200 ps-6 dark:border-zinc-700">
                @foreach ($stages as $stage => $steps)
                    @php($stageDone = $steps->every->isFinished())
                    @php($stageCurrent = $flow->isOpen() && $stage === $flow->current_stage)
                    <li wire:key="st-{{ $stage }}" class="space-y-2">
                        <span @class([
                            'absolute -start-3 flex size-6 items-center justify-center rounded-full text-xs font-semibold ring-4 ring-white dark:ring-zinc-800',
                            'bg-green-500 text-white' => $stageDone,
                            'bg-primary text-primary-foreground' => ! $stageDone && $stageCurrent,
                            'bg-zinc-200 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300' => ! $stageDone && ! $stageCurrent,
                        ])>@if ($stageDone)<flux:icon name="check" variant="micro" />@else{{ $stage }}@endif</span>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Etap :n', ['n' => $stage]) }} @if ($steps->count() > 1)<span class="font-normal">· {{ __('równolegle') }}</span>@endif</div>
                        @foreach ($steps as $step)
                            @php($cl = $step->task ? $step->task->checklistProgress() : ['done' => 0, 'total' => count($step->checklist ?? [])])
                            <details class="group rounded-mci border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900" wire:key="step-{{ $step->id }}" data-flow-step="{{ $step->status }}" @if ($step->status === 'active') open @endif>
                                <summary class="flex cursor-pointer list-none flex-wrap items-center gap-2">
                                    <flux:icon :name="$step->assigneeIcon()" variant="mini" class="text-zinc-400" />
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ $step->name }}</span>
                                    <flux:badge size="sm" :color="$step->statusColor()">{{ $step->statusLabel() }}</flux:badge>
                                    <span class="text-xs text-zinc-500">{{ $step->assigneeLabel() }}</span>
                                    @if ($cl['total'])
                                        <span class="text-xs tabular-nums text-zinc-500">☑ {{ $cl['done'] }}/{{ $cl['total'] }}</span>
                                    @endif
                                    @if ($step->files_count)
                                        <span class="inline-flex items-center gap-0.5 text-xs text-zinc-500"><flux:icon name="paper-clip" variant="micro" class="size-3" />{{ $step->files_count }}</span>
                                    @endif
                                    <flux:icon name="chevron-down" variant="micro" class="ms-auto text-zinc-400 transition group-open:rotate-180" />
                                </summary>
                                <div class="mt-3 space-y-2 text-sm text-zinc-600 dark:text-zinc-300">
                                    @if ($step->instructions)
                                        <p class="whitespace-pre-line">{{ $step->instructions }}</p>
                                    @endif
                                    @if ($step->task && $step->task->checklist->isNotEmpty())
                                        <ul class="space-y-1">
                                            @foreach ($step->task->checklist as $item)
                                                <li class="flex items-center gap-2"><flux:icon :name="$item->is_done ? 'check-circle' : 'stop'" variant="micro" @class(['text-green-600' => $item->is_done, 'text-zinc-300' => ! $item->is_done]) /> <span @class(['line-through opacity-70' => $item->is_done])>{{ $item->body }}</span></li>
                                            @endforeach
                                        </ul>
                                    @elseif ($step->checklist)
                                        <ul class="list-disc ps-5">@foreach ($step->checklist as $item)<li>{{ $item }}</li>@endforeach</ul>
                                    @endif
                                    <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-500">
                                        @if ($step->started_at)<span>{{ __('Start: :date', ['date' => $step->started_at->translatedFormat('j M, H:i')]) }}</span>@endif
                                        @if ($step->dueAt() && ! $step->isFinished())<span @class(['text-red-600 font-medium' => $step->dueAt()->isPast()])>{{ __('Termin: :date', ['date' => $step->dueAt()->translatedFormat('j M')]) }}</span>@endif
                                        @if ($step->completed_at && $step->status === 'done')<span>{{ __('Zrobione :date przez :name', ['date' => $step->completed_at->translatedFormat('j M, H:i'), 'name' => $step->completer?->name ?? '—']) }}</span>@endif
                                        @if (! $step->started_at && $step->status === 'waiting' && $step->due_days)<span>{{ trans_choice('Czas: :count dzień od startu etapu|Czas: :count dni od startu etapu|Czas: :count dni od startu etapu', $step->due_days) }}</span>@endif
                                    </div>
                                    <div class="flex flex-wrap gap-2 pt-1">
                                        @if ($step->task_id && ($isOwner || in_array($step->assignee, $this->keys, true)))
                                            <flux:button size="xs" variant="ghost" icon="arrow-top-right-on-square" :href="route('tasks.show', $step->task_id)" wire:navigate>{{ __('Zadanie') }}</flux:button>
                                        @endif
                                        @if ($isOwner && $flow->isOpen() && ! $step->isFinished())
                                            <flux:button size="xs" variant="ghost" icon="forward" wire:click="skipStep({{ $step->id }})" wire:confirm="{{ __('Pominąć ten krok?') }}">{{ __('Pomiń') }}</flux:button>
                                        @endif
                                    </div>
                                </div>
                            </details>
                        @endforeach
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="space-y-3 lg:col-span-2" data-flow-files>
            <flux:heading size="lg">{{ __('Dokumenty') }}</flux:heading>
            @forelse ($this->documents as $name => $versions)
                <flux:card class="space-y-2 !p-3" wire:key="doc-{{ md5($name) }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex min-w-0 items-center gap-2 font-medium"><flux:icon name="document-text" variant="mini" class="shrink-0 text-primary" /> <span class="truncate">{{ $name }}</span></span>
                        @can('upload', $flow)
                            <flux:button size="xs" variant="ghost" icon="arrow-up-tray" wire:click="newVersion(@js($name))">{{ __('Nowa wersja') }}</flux:button>
                        @endcan
                    </div>
                    <ul class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                        @foreach ($versions as $file)
                            <li class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 py-1.5" data-flow-file>
                                <flux:badge size="sm" :color="$loop->first ? 'sky' : 'zinc'">v{{ $file->version }}</flux:badge>
                                <a href="{{ route('flows.file', [$flow, $file]) }}" class="min-w-0 truncate underline">{{ $file->original_name }}</a>
                                <span class="text-xs text-zinc-500">{{ $file->sizeLabel() }}</span>
                                <span class="w-full text-xs text-zinc-500">
                                    {{ $file->uploader?->name ?? '—' }} · {{ $file->created_at->translatedFormat('j M, H:i') }}
                                    @if ($file->step) · {{ __('krok: :name', ['name' => $file->step->name]) }} @endif
                                </span>
                                @if ($file->note)
                                    <span class="w-full text-xs italic text-zinc-600 dark:text-zinc-400">„{{ $file->note }}”</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </flux:card>
            @empty
                <p class="text-sm text-zinc-500">{{ __('Obieg może działać bez plików. Gdy ktoś doda pismo lub opinię, każda wersja zostanie tu z autorem i krokiem.') }}</p>
            @endforelse

            @can('upload', $flow)
                <form wire:submit="addFile" class="space-y-3 rounded-mci border border-dashed border-zinc-300 p-3 dark:border-zinc-600" data-flow-upload>
                    <flux:input type="file" wire:model="upload" :label="__('Dodaj plik')" />
                    <flux:input wire:model="document" :label="__('Dokument')" :placeholder="__('np. Pismo wychowawcy — puste = nazwa pliku')" list="flow-docs" />
                    <datalist id="flow-docs">@foreach ($this->documents->keys() as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <flux:select wire:model="uploadStep" :label="__('Przy kroku')">
                            <option value="">{{ __('— ogólnie —') }}</option>
                            @foreach ($this->steps->where('status', '!=', 'waiting') as $step)
                                <option value="{{ $step->id }}">{{ $step->stage }}. {{ $step->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model="note" :label="__('Co się zmieniło')" maxlength="500" />
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-zinc-500">{{ __('PDF, Word, Excel, OpenDocument, zdjęcia; do 20 MB') }}</span>
                        <flux:button type="submit" size="sm" variant="primary" icon="arrow-up-tray" wire:loading.attr="disabled" wire:target="upload,addFile">{{ __('Dodaj') }}</flux:button>
                    </div>
                </form>
            @endcan
        </section>
    </div>

    @if ($isOwner && $flow->isOpen())
        <flux:modal name="add-step" class="w-full max-w-lg space-y-4">
            <flux:heading size="lg">{{ __('Dodaj krok') }}</flux:heading>
            <form wire:submit="addStep" class="space-y-3">
                <flux:input wire:model="newStep.name" :label="__('Krok')" required maxlength="150" />
                <flux:error name="steps.0.name" />
                <flux:select wire:model="newStep.assignee" :label="__('Kto wykonuje')">
                    <option value="">{{ __('— wybierz —') }}</option>
                    @foreach ($this->assigneeOptions as $group => $options)
                        <optgroup label="{{ $group }}">
                            @foreach ($options as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </flux:select>
                <flux:error name="steps.0.assignee" />
                <div class="grid grid-cols-2 gap-3">
                    <flux:input type="number" wire:model="newStep.stage" :min="$flow->current_stage" max="50" :label="__('Etap')" :description="__('Bieżący: :n', ['n' => $flow->current_stage])" />
                    <flux:input type="number" min="0" max="365" wire:model="newStep.due_days" :label="__('Dni')" />
                </div>
                <flux:textarea wire:model="newStep.checklist" rows="2" :label="__('Do odhaczenia (każda linia osobno)')" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Anuluj') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Dodaj') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
