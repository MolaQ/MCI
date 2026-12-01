<?php

use App\Domain\Calendar\Agenda;
use App\Domain\Tasks\Actions\SaveTask;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Livewire\Publicly\Home;
use App\Models\Task;
use Livewire\Livewire;

it('moves unfinished tasks from earlier days onto today\'s plan', function () {
    $teacher = userWithRole(Role::Teacher);
    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);

    $old = app(SaveTask::class)->handle($teacher, $this->school, ['title' => 'Oddać dziennik', 'due_date' => now()->subDays(3)->toDateString()]);
    app(SaveTask::class)->handle($teacher, $this->school, ['title' => 'Dzisiejsze', 'due_date' => now()->toDateString()]);
    $done = app(SaveTask::class)->handle($teacher, $this->school, ['title' => 'Zrobione wczoraj', 'due_date' => now()->subDay()->toDateString()]);
    $done->forceFill(['status' => TaskStatus::Done])->save();

    $agenda = app(Agenda::class);
    $today = $agenda->forUser($teacher, $this->school, 'personal', now()->startOfDay(), now()->endOfDay());
    expect($today->pluck('title')->all())->toContain('Oddać dziennik', 'Dzisiejsze')->not->toContain('Zrobione wczoraj')
        ->and($today->firstWhere('title', 'Oddać dziennik')->carried)->toBeTrue();

    // It no longer sits on its old day: it moved.
    $pastDay = now()->subDays(3);
    expect($agenda->forUser($teacher, $this->school, 'personal', $pastDay->copy()->startOfDay(), $pastDay->copy()->endOfDay())->pluck('title'))
        ->not->toContain('Oddać dziennik');

    $home = Livewire::test(Home::class)
        ->assertSee('Oddać dziennik')->assertSee('data-carried', false)
        ->call('postponeTask', $old->id, 'tomorrow');
    expect($home->instance()->today->pluck('title'))->not->toContain('Oddać dziennik');
    expect($old->fresh()->due_at->isTomorrow())->toBeTrue();

    $todayTask = Task::query()->where('title', 'Dzisiejsze')->sole();
    Livewire::test(Home::class)->call('completeTask', $todayTask->id);
    expect($todayTask->fresh()->status)->toBe(TaskStatus::Done);
});

it('lets only the author move the deadline of a task given to someone else', function () {
    $boss = userWithRole(Role::Coordinator);
    $teacher = userWithRole(Role::Teacher);
    actAsSchool($this->school, $boss);
    $task = app(SaveTask::class)->handle($boss, $this->school, ['title' => 'Raport', 'due_date' => now()->subDay()->toDateString()], ['user:'.$teacher->id]);

    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);
    Livewire::test(Home::class)
        ->assertSee('Raport')->assertSet('postponable', [])
        ->call('postponeTask', $task->id, 'week')->assertForbidden();
    expect($task->fresh()->due_at->isYesterday())->toBeTrue();
});
