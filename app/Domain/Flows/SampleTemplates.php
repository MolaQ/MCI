<?php

namespace App\Domain\Flows;

use App\Models\FlowTemplate;
use App\Models\School;
use App\Models\User;

/**
 * Ready-made templates offered on the guide page. "Who" is left empty:
 * the person starting a flow picks the homeroom teacher, psychologist…
 */
class SampleTemplates
{
    /** @return array<string, array{name: string, description: string, steps: list<array<string, mixed>>}> */
    public static function all(): array
    {
        return [
            'opinion' => [
                'name' => __('Opinia do poradni psychologiczno-pedagogicznej'),
                'description' => __('Psycholog zakłada obieg, wychowawca przygotowuje informację o uczniu, psycholog pisze opinię, sekretariat wysyła ją do poradni.'),
                'steps' => [
                    ['stage' => 1, 'name' => __('Wychowawca przygotowuje informację o uczniu'), 'assignee' => '', 'due_days' => 7,
                        'checklist' => [__('Informacja przygotowana'), __('Zebrano uwagi nauczycieli przedmiotów')],
                        'instructions' => __('Dodaj pismo w obiegu (sekcja Dokumenty). Jeśli poprawiasz, wgraj nową wersję — poprzednia zostanie.')],
                    ['stage' => 2, 'name' => __('Psycholog sprawdza informację'), 'assignee' => '', 'due_days' => 3,
                        'checklist' => [__('Wychowawca zwrócił pismo'), __('Nie ma uwag')], 'instructions' => null],
                    ['stage' => 3, 'name' => __('Psycholog pisze opinię do poradni'), 'assignee' => '', 'due_days' => 7,
                        'checklist' => [__('Opinia napisana'), __('Opinia podpisana')], 'instructions' => null],
                    ['stage' => 4, 'name' => __('Sekretariat wysyła pismo do poradni'), 'assignee' => '', 'due_days' => 3,
                        'checklist' => [__('Pismo wysłano do poradni'), __('Kopia w dokumentacji ucznia')], 'instructions' => null],
                ],
            ],
            'open_day' => [
                'name' => __('Przygotowania do dnia otwartego'),
                'description' => __('Kilka osób pracuje równolegle, potem wspólny etap ustawienia sal i podsumowanie.'),
                'steps' => [
                    ['stage' => 1, 'name' => __('Plakat i ogłoszenie na stronie'), 'assignee' => '', 'due_days' => 7, 'checklist' => [__('Plakat gotowy'), __('Ogłoszenie opublikowane')], 'instructions' => null],
                    ['stage' => 1, 'name' => __('Plan sal i stanowisk'), 'assignee' => '', 'due_days' => 7, 'checklist' => [__('Lista stanowisk'), __('Mapa dla gości')], 'instructions' => null],
                    ['stage' => 1, 'name' => __('Zaproszenia dla firm i partnerów'), 'assignee' => '', 'due_days' => 10, 'checklist' => [__('Zaproszenia wysłane'), __('Potwierdzenia zebrane')], 'instructions' => null],
                    ['stage' => 2, 'name' => __('Ustawienie sal w przeddzień'), 'assignee' => '', 'due_days' => 2, 'checklist' => [__('Sale gotowe'), __('Oznakowanie')], 'instructions' => null],
                    ['stage' => 3, 'name' => __('Podsumowanie i zdjęcia'), 'assignee' => '', 'due_days' => 5, 'checklist' => [__('Relacja na stronie')], 'instructions' => null],
                ],
            ],
            'system_test' => [
                'name' => __('Testy systemu SOWA'),
                'description' => __('Zadania do sprawdzenia funkcji przed wdrożeniem. Każdy tester odhacza, co działa. Jeśli coś nie działa, nie odhacza punktu, tylko dodaje w obiegu plik „Błędy” (zrzut ekranu) z notatką.'),
                'steps' => [
                    ['stage' => 1, 'name' => __('Logowanie, motyw i telefon'), 'assignee' => '', 'due_days' => 3, 'instructions' => __('Zaloguj się na komputerze i na telefonie.'),
                        'checklist' => [__('Po zalogowaniu widzę plan dnia na stronie głównej'), __('Motyw jasny / ciemny / systemowy zostaje po odświeżeniu'), __('Na telefonie strona mieści się bez przewijania w bok')]],
                    ['stage' => 1, 'name' => __('Plan dnia i kalendarz'), 'assignee' => '', 'due_days' => 3, 'instructions' => __('Dodaj sobie zadanie osobiste z terminem na wczoraj.'),
                        'checklist' => [__('Zadanie z wczoraj jest dziś w planie jako „Niezrobione”'), __('Przycisk „Przesuń” przenosi je na jutro'), __('Kliknięty dzień w kalendarzu pokazuje swoje sprawy'), __('Przełącznik Moje / Szkoła zmienia zawartość planu')]],
                    ['stage' => 1, 'name' => __('Komunikaty'), 'assignee' => '', 'due_days' => 3, 'instructions' => null,
                        'checklist' => [__('Komunikat do jednej grupy widzą tylko jej członkowie'), __('Komunikat pilny pojawia się w pasku „Uwaga”'), __('Komunikat o wydarzeniu widać na stronie wydarzenia')]],
                    ['stage' => 2, 'name' => __('Wydarzenia'), 'assignee' => '', 'due_days' => 4, 'instructions' => null,
                        'checklist' => [__('Wydarzenie dla wybranej grupy z organizatorem zapisuje się'), __('Odbiorcy i organizator widzą je w widoku „Moje”'), __('Pozostali nie mają go w „Moje”')]],
                    ['stage' => 2, 'name' => __('Zadania dla innych'), 'assignee' => '', 'due_days' => 4, 'instructions' => null,
                        'checklist' => [__('Zadanie przydzielone koledze jest w jego planie dnia'), __('Kolega oznacza je ✓, a autor dostaje powiadomienie w dzwonku'), __('Termin zadania od kogoś innego nie da się przesunąć')]],
                    ['stage' => 2, 'name' => __('Grupy prywatne'), 'assignee' => '', 'due_days' => 4, 'instructions' => null,
                        'checklist' => [__('Grupę prywatną zakładam sama/sam i dodaję osobę'), __('Dyrekcja nie widzi tej grupy na liście grup'), __('Zadanie dla grupy prywatnej widzą tylko jej członkowie')]],
                    ['stage' => 3, 'name' => __('Obiegi dokumentów'), 'assignee' => '', 'due_days' => 5, 'instructions' => __('Załóż obieg z szablonu „Opinia do poradni” z dwiema osobami.'),
                        'checklist' => [__('Krok pierwszego etapu trafia do zadań wykonawcy'), __('Plik i jego nowa wersja widać jako v1 i v2 z autorem'), __('Po „Zrobione” obieg przechodzi do etapu 2'), __('Osoba spoza obiegu nie ma do niego dostępu')]],
                    ['stage' => 3, 'name' => __('Wnioski i decyzje'), 'assignee' => '', 'due_days' => 5, 'instructions' => null,
                        'checklist' => [__('Wniosek z szablonu trafia do zatwierdzającego'), __('Zatwierdzający widzi go w „Czeka na Ciebie”'), __('Po decyzji wnioskujący widzi wynik')]],
                    ['stage' => 4, 'name' => __('Podsumowanie testów'), 'assignee' => '', 'due_days' => 2, 'instructions' => __('Przejrzyj etapy obiegu: co odhaczone, co nie, i pliki „Błędy”.'),
                        'checklist' => [__('Wszystkie kroki zrobione albo opisane w „Błędy”'), __('Lista poprawek przekazana dalej')]],
                ],
            ],
        ];
    }

    public static function install(string $key, User $owner, School $school): FlowTemplate
    {
        $sample = self::all()[$key] ?? abort(404);

        return FlowTemplate::query()->firstOrCreate(
            ['school_id' => $school->id, 'created_by' => $owner->id, 'name' => $sample['name']],
            ['description' => $sample['description'], 'steps' => $sample['steps'], 'is_shared' => true],
        );
    }
}
