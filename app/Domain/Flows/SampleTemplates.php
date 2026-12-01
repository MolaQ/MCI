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
