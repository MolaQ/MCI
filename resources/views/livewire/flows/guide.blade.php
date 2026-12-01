<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center gap-2">
        <flux:button :href="route('flows.index')" wire:navigate variant="ghost" size="sm" icon="arrow-left">{{ __('Obiegi dokumentów') }}</flux:button>
    </div>
    <x-ui.page-header :title="__('Jak działają obiegi dokumentów')" :subtitle="__('Sprawa w kilku krokach, którą prowadzi jedna osoba, a wykonują różne osoby po kolei lub równolegle.')" />

    <flux:card class="space-y-4 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
        <ol class="list-decimal space-y-3 ps-5">
            <li><strong>{{ __('Zakładasz obieg') }}</strong> — {{ __('od zera albo z szablonu. Ty go prowadzisz: widzisz wszystkie etapy, możesz dodać lub pominąć krok i zatrzymać obieg.') }}</li>
            <li><strong>{{ __('Kroki i etapy') }}</strong> — {{ __('każdy krok ma wykonawcę: osobę, grupę (np. zespół wychowawców) lub rolę. Kroki z tym samym numerem etapu idą równolegle; kolejny etap rusza, gdy wszystkie kroki poprzedniego są zrobione.') }}</li>
            <li><strong>{{ __('Krok = zadanie') }}</strong> — {{ __('gdy etap rusza, wykonawca dostaje zadanie z listą do odhaczenia (np. „wychowawca zwrócił pismo”, „nie ma uwag”) i terminem. Widzi je w Zadaniach, w kalendarzu i w dzwonku. Oznaczenie zadania jako zrobione przesuwa obieg dalej.') }}</li>
            <li><strong>{{ __('Pliki z historią') }}</strong> — {{ __('każdy uczestnik może dodać plik. Nowy plik pod tą samą nazwą dokumentu to kolejna wersja — poprzednie zostają, z autorem, datą i krokiem, więc widać, jak dokument się zmieniał. Obieg może też działać zupełnie bez plików.') }}</li>
            <li><strong>{{ __('Poufność') }}</strong> — {{ __('obieg widzi tylko prowadzący i wykonawcy kroków. Dyrekcja nie widzi obiegów, w których nie bierze udziału.') }}</li>
            <li><strong>{{ __('Wydarzenia') }}</strong> — {{ __('na stronie wydarzenia (np. dnia otwartego) przycisk „Plan przygotowań” zakłada obieg powiązany z wydarzeniem.') }}</li>
        </ol>
    </flux:card>

    <section class="space-y-3" data-flow-samples>
        <flux:heading size="lg">{{ __('Przykładowe szablony') }}</flux:heading>
        @foreach ($samples as $key => $sample)
            <flux:card class="space-y-3" wire:key="s-{{ $key }}">
                <flux:heading>{{ $sample['name'] }}</flux:heading>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $sample['description'] }}</p>
                <ol class="space-y-1 text-sm">
                    @foreach (collect($sample['steps'])->groupBy('stage') as $stage => $steps)
                        <li class="flex gap-2"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">{{ $stage }}</span>
                            <span>{{ $steps->pluck('name')->join(' ∥ ') }}</span></li>
                    @endforeach
                </ol>
                <flux:button size="sm" variant="primary" icon="plus" wire:click="install('{{ $key }}')" data-install-sample="{{ $key }}">{{ __('Dodaj do moich szablonów i użyj') }}</flux:button>
            </flux:card>
        @endforeach
    </section>
</div>
