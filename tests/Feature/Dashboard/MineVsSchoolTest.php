<?php

use App\Domain\Calendar\Agenda;
use App\Domain\Communication\Actions\PublishAnnouncement;
use App\Enums\Role;
use App\Livewire\Communication\Compose;
use App\Livewire\Events\Edit as EventEdit;
use App\Livewire\Events\Show as EventShow;
use App\Livewire\Publicly\Home;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\Group;
use App\Models\School;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Saves an event through the form, addressed to $audience, organised by $organizers. */
function addressedEvent(string $title, array $audience, array $organizers = [], string $time = '10:00'): Event
{
    Livewire::test(EventEdit::class)
        ->set('title', $title)->set('category', 'other')
        ->set('date', now()->toDateString())->set('start_time', $time)
        ->set('audience', $audience)->set('organizerIds', $organizers)
        ->call('save')->assertHasNoErrors();

    return Event::query()->where('title', $title)->sole();
}

it('shows in "Moje" only events addressed to me or run by me, and everything in "Szkoła"', function () {
    $coordinator = userWithRole(Role::Coordinator);
    $tutor = userWithRole(Role::Teacher);
    $other = userWithRole(Role::Teacher);
    $tutors = Group::factory()->create(['name' => 'Wychowawcy']);
    $tutors->members()->attach($tutor->id, ['role' => 'member']);
    $parent = Group::factory()->create(['name' => 'Nauczyciele']);
    $sub = Group::factory()->create(['name' => 'Matematycy', 'parent_id' => $parent->id]);
    $sub->members()->attach($other->id, ['role' => 'member']);

    actAsSchool($this->school, $coordinator);
    $this->actingAs($coordinator);
    addressedEvent('Zebranie wychowawców', ['group:'.$tutors->id], time: '08:00');
    addressedEvent('Apel', ['everyone'], time: '09:00');
    addressedEvent('Próba poloneza', ['user:'.$other->id], time: '11:00');
    addressedEvent('Szkolenie BHP', ['role:teacher'], time: '12:00');
    addressedEvent('Dzień otwarty', ['group:'.$sub->id], [$tutor->id], '13:00');
    Event::query()->create(['school_id' => $this->school->id, 'title' => 'Stare wydarzenie', 'category' => 'other', 'starts_at' => now()->setTime(14, 0), 'visibility' => 'school_only']);

    $titles = fn ($user, $mode) => app(Agenda::class)->forUser($user, $this->school, $mode, now()->startOfDay(), now()->endOfDay())->pluck('title')->all();

    expect($titles($tutor, 'personal'))->toEqualCanonicalizing(['Zebranie wychowawców', 'Apel', 'Szkolenie BHP', 'Dzień otwarty', 'Stare wydarzenie'])
        ->and($titles($other, 'personal'))->toEqualCanonicalizing(['Apel', 'Próba poloneza', 'Szkolenie BHP', 'Dzień otwarty', 'Stare wydarzenie'])
        ->and($titles($tutor, 'school'))->toHaveCount(6);

    // A group sent "with subgroups" reaches members of its subgroups.
    $this->actingAs($coordinator);
    $e = addressedEvent('Rada', ['group:'.$parent->id], time: '15:00');
    expect($titles($other, 'personal'))->not->toContain('Rada');
    Livewire::test(EventEdit::class, ['event' => $e])->set('includeSubgroups', true)->call('save')->assertHasNoErrors();
    expect($titles($other, 'personal'))->toContain('Rada');

    // The event page says who it is for and who runs it.
    $this->actingAs($tutor);
    Livewire::test(EventShow::class, ['event' => Event::query()->where('title', 'Dzień otwarty')->sole()])
        ->assertSee('Matematycy')->assertSee($tutor->name);
});

it('needs an audience inside the school', function () {
    $coordinator = userWithRole(Role::Coordinator);
    $outsider = userWithRole(Role::Teacher, school: School::factory()->create());
    actAsSchool($this->school, $coordinator);
    $this->actingAs($coordinator);

    Livewire::test(EventEdit::class)->set('title', 'X')->set('date', now()->toDateString())->set('start_time', '10:00')
        ->set('audience', [])->call('save')->assertHasErrors('audience')
        ->set('audience', ['user:'.$outsider->id])->call('save')->assertHasErrors('audience');
    expect(Event::query()->count())->toBe(0);
});

it('switches the front between "Moje" and "Szkoła" and remembers the choice', function () {
    $coordinator = userWithRole(Role::Coordinator);
    $teacher = userWithRole(Role::Teacher);
    actAsSchool($this->school, $coordinator);
    $this->actingAs($coordinator);
    addressedEvent('Narada kierowników', ['user:'.$coordinator->id]);

    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);
    $c = Livewire::test(Home::class)->assertSee('data-view-switch', false);
    expect($c->instance()->today->pluck('title')->all())->not->toContain('Narada kierowników');

    $c->call('setView', 'school');
    expect($c->instance()->today->pluck('title')->all())->toContain('Narada kierowników')
        ->and($teacher->fresh()->notification_prefs['calendar'])->toBe('school');
});

it('links a message to an event and raises it on the day of the event', function () {
    $coordinator = userWithRole(Role::Coordinator);
    $teacher = userWithRole(Role::Teacher);
    actAsSchool($this->school, $coordinator);
    $this->actingAs($coordinator);
    $event = addressedEvent('Dzień otwarty ZST', ['everyone']);
    $event->update(['starts_at' => now()->addDays(3)->setTime(10, 0)]);

    Livewire::withQueryParams(['wydarzenie' => $event->id])->test(Compose::class)
        ->assertSee('data-compose-event', false)
        ->set('title', 'Stanowisko Signify obok drzwi')->set('body', '<p>Zmiana organizacji.</p>')
        ->set('audience', ['role:teacher'])->call('save')->assertHasNoErrors();
    $a = Announcement::query()->where('title', 'Stanowisko Signify obok drzwi')->sole();
    expect($a->event_id)->toBe($event->id);

    // Another school's event cannot be linked.
    $foreign = Event::query()->create(['school_id' => School::factory()->create()->id, 'title' => 'Obce', 'category' => 'other', 'starts_at' => now(), 'visibility' => 'school_only']);
    expect(fn () => app(PublishAnnouncement::class)->handle($coordinator, $this->school, ['title' => 'X', 'body' => '<p>x</p>', 'event_id' => $foreign->id], ['role:teacher']))
        ->toThrow(ValidationException::class);

    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);
    $a->recipients()->updateExistingPivot($teacher->id, ['read_at' => now()]);
    $a->update(['published_at' => now()->subDay()]);
    Livewire::test(EventShow::class, ['event' => $event])->assertSee('Stanowisko Signify obok drzwi');
    // Read and not today: no attention bar yet; on the day of the event it is back.
    expect(Livewire::test(Home::class)->instance()->myAnnouncements->pluck('id')->all())->not->toContain($a->id);
    $this->travelTo(now()->addDays(3)->setTime(8, 0));
    Livewire::test(Home::class)->assertSee('data-attention', false)->assertSee('Stanowisko Signify obok drzwi');
});
