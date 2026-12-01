<?php

use App\Domain\Flows\FlowEngine;
use App\Domain\Flows\SampleTemplates;
use App\Domain\Tasks\Actions\ChangeTaskStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Livewire\Flows\Create;
use App\Livewire\Flows\Guide;
use App\Livewire\Flows\Index;
use App\Livewire\Flows\Show;
use App\Livewire\Flows\Templates;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Flow;
use App\Models\FlowTemplate;
use App\Models\Group;
use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function startOpinionFlow($test, $psychologist, $homeroom, $secretary): Flow
{
    return app(FlowEngine::class)->create($psychologist, $test->school, ['title' => 'Opinia — Jan K.'], [
        ['stage' => 1, 'name' => 'Pismo wychowawcy', 'assignee' => 'user:'.$homeroom->id, 'due_days' => 7, 'checklist' => ['Pismo zwrócone', 'Nie ma uwag']],
        ['stage' => 2, 'name' => 'Opinia psychologa', 'assignee' => 'user:'.$psychologist->id],
        ['stage' => 3, 'name' => 'Wysyłka', 'assignee' => 'user:'.$secretary->id],
    ]);
}

it('runs stages in order: each step becomes a task and finishing it moves the flow on', function () {
    [$psych, $homeroom, $secretary] = [userWithRole(Role::Teacher), userWithRole(Role::Teacher), userWithRole(Role::Staff)];
    actAsSchool($this->school, $psych);

    $flow = startOpinionFlow($this, $psych, $homeroom, $secretary);
    $steps = $flow->steps()->get();
    expect($flow->status)->toBe('in_progress')
        ->and($steps->pluck('status')->all())->toBe(['active', 'waiting', 'waiting']);

    $task = Task::query()->findOrFail($steps[0]->task_id);
    expect($task->flow_step_id)->toBe($steps[0]->id)
        ->and($task->checklist()->count())->toBe(2)
        ->and($task->due_at->isSameDay(now()->addDays(7)))->toBeTrue()
        ->and(Task::query()->assignedTo($homeroom)->whereKey($task->id)->exists())->toBeTrue();

    actAsSchool($this->school, $homeroom);
    app(ChangeTaskStatus::class)->handle($homeroom, $task, TaskStatus::Done);

    $flow->refresh();
    $steps = $flow->steps()->get();
    expect($flow->current_stage)->toBe(2)
        ->and($steps[0]->status)->toBe('done')
        ->and($steps[0]->completed_by)->toBe($homeroom->id)
        ->and($steps[1]->status)->toBe('active');

    actAsSchool($this->school, $psych);
    app(ChangeTaskStatus::class)->handle($psych, Task::query()->findOrFail($steps[1]->task_id), TaskStatus::Done);
    actAsSchool($this->school, $secretary);
    app(ChangeTaskStatus::class)->handle($secretary, Task::query()->findOrFail($flow->steps()->get()[2]->task_id), TaskStatus::Done);

    expect($flow->fresh()->status)->toBe('completed')->and($flow->fresh()->completed_at)->not->toBeNull();
});

it('runs steps with the same stage number in parallel', function () {
    $owner = userWithRole(Role::Coordinator);
    [$a, $b] = [userWithRole(Role::Teacher), userWithRole(Role::Teacher)];
    actAsSchool($this->school, $owner);

    $flow = app(FlowEngine::class)->create($owner, $this->school, ['title' => 'Dzień otwarty'], [
        ['stage' => 1, 'name' => 'Plakat', 'assignee' => 'user:'.$a->id],
        ['stage' => 1, 'name' => 'Stanowiska', 'assignee' => 'user:'.$b->id],
        ['stage' => 2, 'name' => 'Podsumowanie', 'assignee' => 'user:'.$owner->id],
    ]);
    $steps = $flow->steps()->get();
    expect($steps->where('status', 'active'))->toHaveCount(2);

    actAsSchool($this->school, $a);
    app(ChangeTaskStatus::class)->handle($a, Task::query()->find($steps[0]->task_id), TaskStatus::Done);
    expect($flow->fresh()->current_stage)->toBe(1)->and($flow->steps()->get()[2]->status)->toBe('waiting');

    // The owner skips the other one: the stage is over.
    actAsSchool($this->school, $owner);
    app(FlowEngine::class)->skip($owner, $steps[1]->fresh());
    expect($flow->fresh()->current_stage)->toBe(2)
        ->and(Task::query()->find($steps[1]->task_id)->status)->toBe(TaskStatus::Cancelled)
        ->and($flow->steps()->get()[2]->status)->toBe('active');
});

it('shows a flow only to its owner and the people its steps are for — not to management', function () {
    [$psych, $homeroom, $secretary] = [userWithRole(Role::Teacher), userWithRole(Role::Teacher), userWithRole(Role::Staff)];
    $head = userWithRole(Role::Coordinator);
    $admin = admin();
    actAsSchool($this->school, $psych);
    $flow = startOpinionFlow($this, $psych, $homeroom, $secretary);
    $task = Task::query()->find($flow->steps()->first()->task_id);

    foreach ([$psych, $homeroom, $secretary] as $insider) {
        actAsSchool($this->school, $insider);
        expect($insider->can('view', $flow))->toBeTrue();
    }
    foreach ([$head, $admin] as $outsider) {
        actAsSchool($this->school, $outsider);
        $this->actingAs($outsider);
        expect($outsider->can('view', $flow))->toBeFalse()
            ->and($outsider->can('view', $task))->toBeFalse();
        $this->get(route('flows.show', $flow))->assertForbidden();
        Livewire::test(Index::class)->call('setView', 'leading')->assertDontSee('Opinia — Jan K.');
    }

    // Only the owner steers it.
    actAsSchool($this->school, $homeroom);
    expect(fn () => app(FlowEngine::class)->cancel($homeroom, $flow))->toThrow(AuthorizationException::class);
});

it('lists what waits for me, what I lead and what I take part in', function () {
    [$psych, $homeroom, $secretary] = [userWithRole(Role::Teacher), userWithRole(Role::Teacher), userWithRole(Role::Staff)];
    actAsSchool($this->school, $psych);
    startOpinionFlow($this, $psych, $homeroom, $secretary);

    actAsSchool($this->school, $homeroom);
    $this->actingAs($homeroom);
    Livewire::test(Index::class)->assertSet('view', 'waiting')->assertSee('Opinia — Jan K.')->assertSee('Pismo wychowawcy');

    actAsSchool($this->school, $secretary);
    $this->actingAs($secretary);
    Livewire::test(Index::class)->assertSet('view', 'taking_part')->assertSee('Opinia — Jan K.');

    actAsSchool($this->school, $psych);
    $this->actingAs($psych);
    Livewire::test(Index::class)->assertSet('view', 'leading')->assertSee('Opinia — Jan K.');
});

it('routes a step to a group or role: any member finishes it', function () {
    $owner = userWithRole(Role::Teacher);
    $member = userWithRole(Role::Teacher);
    $group = Group::factory()->create(['school_id' => $this->school->id, 'name' => 'Zespół wychowawców']);
    $group->members()->attach($member->id, ['role' => 'member']);
    actAsSchool($this->school, $owner);

    $flow = app(FlowEngine::class)->create($owner, $this->school, ['title' => 'Ankieta'], [
        ['stage' => 1, 'name' => 'Zebrać ankiety', 'assignee' => 'group:'.$group->id],
    ]);

    actAsSchool($this->school, $member);
    expect($member->can('view', $flow))->toBeTrue();
    app(ChangeTaskStatus::class)->handle($member, Task::query()->find($flow->steps()->first()->task_id), TaskStatus::Done);
    expect($flow->fresh()->status)->toBe('completed');
});

it('rejects people, groups and events from outside the school', function () {
    $owner = userWithRole(Role::Teacher);
    $stranger = User::factory()->create();
    actAsSchool($this->school, $owner);

    expect(fn () => app(FlowEngine::class)->create($owner, $this->school, ['title' => 'X'], [
        ['stage' => 1, 'name' => 'Krok', 'assignee' => 'user:'.$stranger->id],
    ]))->toThrow(ValidationException::class)
        ->and(fn () => app(FlowEngine::class)->create($owner, $this->school, ['title' => 'X'], [
            ['stage' => 1, 'name' => 'Krok', 'assignee' => ''],
        ]))->toThrow(ValidationException::class);
});

it('keeps every version of a document with its author and step', function () {
    Storage::fake('local');
    [$psych, $homeroom, $secretary] = [userWithRole(Role::Teacher), userWithRole(Role::Teacher), userWithRole(Role::Staff)];
    $outsider = userWithRole(Role::Coordinator);
    actAsSchool($this->school, $psych);
    $flow = startOpinionFlow($this, $psych, $homeroom, $secretary);

    actAsSchool($this->school, $homeroom);
    $this->actingAs($homeroom);
    Livewire::test(Show::class, ['flow' => $flow])
        ->assertSee('data-flow-my-step', false)
        ->set('upload', UploadedFile::fake()->create('pismo.pdf', 100, 'application/pdf'))
        ->set('document', 'Pismo wychowawcy')
        ->call('addFile')->assertHasNoErrors()
        ->set('upload', UploadedFile::fake()->create('pismo-poprawione.pdf', 120, 'application/pdf'))
        ->set('document', 'Pismo wychowawcy')->set('note', 'Poprawione daty')
        ->call('addFile')->assertHasNoErrors()
        ->assertSee('v2')->assertSee('Poprawione daty');

    $files = $flow->files()->get();
    expect($files)->toHaveCount(2)
        ->and($files->pluck('version')->sort()->values()->all())->toBe([1, 2])
        ->and($files->every(fn ($f) => $f->uploaded_by === $homeroom->id && $f->step_id === $flow->steps()->first()->id))->toBeTrue();

    $this->get(route('flows.file', [$flow, $files->first()]))->assertOk();

    actAsSchool($this->school, $outsider);
    $this->actingAs($outsider);
    $this->get(route('flows.file', [$flow, $files->first()]))->assertForbidden();

    // Executable uploads are refused.
    actAsSchool($this->school, $homeroom);
    $this->actingAs($homeroom);
    Livewire::test(Show::class, ['flow' => $flow])
        ->set('upload', UploadedFile::fake()->create('virus.php', 1, 'text/x-php'))
        ->call('addFile')->assertHasErrors('upload');
});

it('completes the current step from the flow page and lets the owner add a step', function () {
    [$psych, $homeroom, $secretary] = [userWithRole(Role::Teacher), userWithRole(Role::Teacher), userWithRole(Role::Staff)];
    actAsSchool($this->school, $psych);
    $flow = startOpinionFlow($this, $psych, $homeroom, $secretary);

    actAsSchool($this->school, $homeroom);
    $this->actingAs($homeroom);
    Livewire::test(Show::class, ['flow' => $flow])
        ->call('completeStep', $flow->steps()->first()->id)
        ->assertSee(__('Etap :n', ['n' => 2]));
    expect($flow->fresh()->current_stage)->toBe(2);

    actAsSchool($this->school, $psych);
    $this->actingAs($psych);
    Livewire::test(Show::class, ['flow' => $flow])
        ->set('newStep.name', 'Konsultacja z pedagogiem')
        ->set('newStep.assignee', 'user:'.$homeroom->id)
        ->call('addStep')->assertHasNoErrors();
    expect($flow->steps()->where('name', 'Konsultacja z pedagogiem')->value('status'))->toBe('active');
});

it('starts a flow from the screen, saves it as a template and offers my templates first', function () {
    $teacher = userWithRole(Role::Teacher);
    $homeroom = userWithRole(Role::Teacher);
    $other = userWithRole(Role::Teacher);
    actAsSchool($this->school, $other);
    FlowTemplate::query()->create(['school_id' => $this->school->id, 'created_by' => $other->id, 'name' => 'A — cudzy', 'steps' => [['stage' => 1, 'name' => 'x', 'assignee' => '']], 'is_shared' => true]);
    FlowTemplate::query()->create(['school_id' => $this->school->id, 'created_by' => $other->id, 'name' => 'B — prywatny', 'steps' => [['stage' => 1, 'name' => 'x', 'assignee' => '']], 'is_shared' => false]);

    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);
    Livewire::test(Create::class)
        ->set('title', 'Zgoda na wycieczkę')
        ->set('steps.0.name', 'Zebrać zgody')->set('steps.0.assignee', 'user:'.$homeroom->id)->set('steps.0.checklist', "18 z 26\nLista do sekretariatu")
        ->call('addStep', false)
        ->set('steps.1.name', 'Zatwierdzić')->set('steps.1.assignee', 'user:'.$teacher->id)
        ->set('saveAsTemplate', true)->set('templateName', 'Z — mój szablon')
        ->call('save')->assertHasNoErrors()->assertRedirect();

    $flow = Flow::query()->where('title', 'Zgoda na wycieczkę')->sole();
    expect($flow->steps()->pluck('stage')->all())->toBe([1, 2])
        ->and($flow->steps()->first()->checklist)->toBe(['18 z 26', 'Lista do sekretariatu']);

    Livewire::test(Templates::class)
        ->assertSeeInOrder(['Z — mój szablon', 'A — cudzy'])
        ->assertDontSee('B — prywatny');
});

it('installs a sample template from the guide', function () {
    $teacher = userWithRole(Role::Teacher);
    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);

    Livewire::test(Guide::class)->call('install', 'opinion')->assertRedirect();
    $template = FlowTemplate::query()->where('created_by', $teacher->id)->sole();
    expect($template->name)->toBe(SampleTemplates::all()['opinion']['name'])
        ->and($template->stageCount())->toBe(4);

    Livewire::withQueryParams(['szablon' => $template->id])->test(Create::class)
        ->assertSet('title', $template->name)->assertCount('steps', 4);
});

it('plans an event as a flow linked to it', function () {
    $owner = userWithRole(Role::Coordinator);
    $teacher = userWithRole(Role::Teacher);
    actAsSchool($this->school, $owner);
    $this->actingAs($owner);
    $event = Event::query()->create(['school_id' => $this->school->id, 'owner_id' => $owner->id, 'title' => 'Drzwi otwarte', 'category' => 'ceremony', 'visibility' => 'school_only', 'starts_at' => now()->addDays(10)]);

    $this->get(route('events.show', $event))->assertSee('data-event-plan-button', false);
    Livewire::withQueryParams(['wydarzenie' => $event->id])->test(Create::class)
        ->assertSet('title', 'Przygotowania: Drzwi otwarte')
        ->set('steps.0.name', 'Stanowisko Signify')->set('steps.0.assignee', 'user:'.$teacher->id)
        ->call('save')->assertHasNoErrors();

    $flow = Flow::query()->where('event_id', $event->id)->sole();
    expect(Task::query()->find($flow->steps()->first()->task_id)->event_id)->toBe($event->id);
    $this->get(route('events.show', $event))->assertSee('data-event-flows', false);
});

it('escapes step text in the task, locks flow tasks against editing and refuses reopening after the flow moved on', function () {
    [$psych, $homeroom, $secretary] = [userWithRole(Role::Teacher), userWithRole(Role::Teacher), userWithRole(Role::Staff)];
    actAsSchool($this->school, $psych);
    $flow = app(FlowEngine::class)->create($psych, $this->school, ['title' => 'T'], [
        ['stage' => 1, 'name' => 'A', 'assignee' => 'user:'.$homeroom->id, 'instructions' => '<script>alert(1)</script>'],
        ['stage' => 2, 'name' => 'B', 'assignee' => 'user:'.$secretary->id],
    ]);
    $task = Task::query()->find($flow->steps()->first()->task_id);
    expect($task->description)->not->toContain('<script>')->toContain('&lt;script&gt;')
        ->and($psych->can('update', $task))->toBeFalse()
        ->and($psych->can('delete', $task))->toBeFalse();

    actAsSchool($this->school, $homeroom);
    expect($homeroom->can('work', $task))->toBeTrue();
    app(ChangeTaskStatus::class)->handle($homeroom, $task, TaskStatus::Done);
    expect(fn () => app(ChangeTaskStatus::class)->handle($homeroom, $task->fresh(), TaskStatus::Todo))
        ->toThrow(ValidationException::class);
    expect(AuditLog::query()->where('subject_type', 'task')->where('subject_id', $task->id)->exists())->toBeFalse();
});

it('ends access when a participant leaves the school and hides private group names from non-members', function () {
    $owner = userWithRole(Role::Teacher);
    $other = userWithRole(Role::Teacher);
    actAsSchool($this->school, $owner);
    $this->actingAs($owner);
    $private = Group::query()->create(['school_id' => $this->school->id, 'name' => 'Tajny zespół', 'type' => 'custom', 'membership_mode' => 'managed', 'is_private' => true]);
    $private->members()->attach($owner->id, ['role' => 'leader']);

    $flow = app(FlowEngine::class)->create($owner, $this->school, ['title' => 'Mieszany'], [
        ['stage' => 1, 'name' => 'Zespół', 'assignee' => 'group:'.$private->id],
        ['stage' => 1, 'name' => 'Ktoś', 'assignee' => 'user:'.$other->id],
    ]);

    actAsSchool($this->school, $other);
    $this->actingAs($other);
    Livewire::test(Show::class, ['flow' => $flow])->assertDontSee('Tajny zespół')->assertSee('grupa prywatna');

    $other->schools()->updateExistingPivot($this->school->id, ['status' => 'suspended']);
    expect($other->fresh()->can('view', $flow))->toBeFalse();
});

it('refuses linking an event the owner cannot see and adding steps to a finished flow', function () {
    $owner = userWithRole(Role::Teacher);
    actAsSchool($this->school, $owner);
    $hidden = Event::query()->create(['school_id' => $this->school->id, 'owner_id' => userWithRole(Role::Coordinator)->id, 'title' => 'Tajne', 'category' => 'ceremony', 'visibility' => 'private_group', 'starts_at' => now()->addDay()]);

    expect(fn () => app(FlowEngine::class)->create($owner, $this->school, ['title' => 'X', 'event_id' => $hidden->id], [
        ['stage' => 1, 'name' => 'Krok', 'assignee' => 'user:'.$owner->id],
    ]))->toThrow(ValidationException::class);

    $flow = app(FlowEngine::class)->create($owner, $this->school, ['title' => 'Y'], [['stage' => 1, 'name' => 'Krok', 'assignee' => 'user:'.$owner->id]]);
    app(FlowEngine::class)->cancel($owner, $flow);
    expect(fn () => app(FlowEngine::class)->addStep($owner, $flow->fresh(), ['stage' => 1, 'name' => 'Nowy', 'assignee' => 'user:'.$owner->id]))
        ->toThrow(ValidationException::class);
});
