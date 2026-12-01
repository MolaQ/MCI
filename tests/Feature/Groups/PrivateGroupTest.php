<?php

use App\Domain\Tasks\Actions\SaveTask;
use App\Enums\Role;
use App\Livewire\Groups\Edit;
use App\Livewire\Groups\Index;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\Task;
use Livewire\Livewire;

it('lets anyone start a private group that only its members know exists', function () {
    $teacher = userWithRole(Role::Teacher);
    $friend = userWithRole(Role::Teacher);
    $head = userWithRole(Role::Coordinator);
    $admin = admin();

    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);
    Livewire::test(Index::class)->assertSee('data-new-private-group', false);
    Livewire::withQueryParams(['prywatna' => 1])->test(Edit::class)
        ->assertSee('data-private-note', false)
        ->set('name', 'Kawa w czwartki')->call('save')->assertHasNoErrors();

    $group = Group::query()->where('name', 'Kawa w czwartki')->sole();
    expect($group->is_private)->toBeTrue()
        ->and($teacher->leadsGroup($group))->toBeTrue()
        ->and(AuditLog::query()->where('subject_type', 'group')->where('subject_id', $group->id)->exists())->toBeFalse();
    $group->members()->attach($friend->id, ['role' => 'member']);

    // A task for the group: members see it, the head teacher does not.
    $task = app(SaveTask::class)->handle($teacher, $this->school, ['title' => 'Kupić ekspres', 'due_date' => now()->addDay()->toDateString()], ['group:'.$group->id]);

    foreach ([$head, $admin] as $outsider) {
        actAsSchool($this->school, $outsider);
        $this->actingAs($outsider);
        expect(Group::query()->whereKey($group->id)->exists())->toBeFalse();
        Livewire::test(Index::class)->assertDontSee('Kawa w czwartki');
        $this->get(route('groups.show', $group->id))->assertNotFound();
        expect($outsider->can('view', Task::query()->find($task->id)))->toBeFalse();
    }

    actAsSchool($this->school, $friend);
    $this->actingAs($friend);
    Livewire::test(Index::class)->assertSee('Kawa w czwartki');
    expect($friend->can('view', $task))->toBeTrue()
        ->and($friend->can('update', $group))->toBeFalse();

    // Without a signed-in person (queue, scheduler) every group resolves.
    auth()->logout();
    expect(Group::query()->whereKey($group->id)->exists())->toBeTrue();
});

it('keeps slugs unique across private groups and allows no invite links into them', function () {
    $a = userWithRole(Role::Teacher);
    $b = userWithRole(Role::Admin);
    actAsSchool($this->school, $a);
    $this->actingAs($a);
    $private = Group::query()->create(['school_id' => $this->school->id, 'name' => 'Kółko', 'type' => 'custom', 'membership_mode' => 'managed', 'is_private' => true]);
    $private->members()->attach($a->id, ['role' => 'leader']);
    expect($a->can('invite', $private))->toBeFalse();

    actAsSchool($this->school, $b);
    $this->actingAs($b);
    $public = Group::query()->create(['school_id' => $this->school->id, 'name' => 'Kółko', 'type' => 'custom', 'membership_mode' => 'managed']);
    expect($public->slug)->not->toBe($private->slug);
});
