<?php

use App\Domain\Flows\FlowEngine;
use App\Enums\Role;
use App\Livewire\Publicly\Home;
use App\Models\FlowStep;
use Livewire\Livewire;

it('shows what waits for me: my flow step, and to the owner a flow stuck past its deadline', function () {
    $owner = userWithRole(Role::Teacher);
    $doer = userWithRole(Role::Teacher);
    actAsSchool($this->school, $owner);
    $flow = app(FlowEngine::class)->create($owner, $this->school, ['title' => 'Opinia testowa'], [
        ['stage' => 1, 'name' => 'Pismo', 'assignee' => 'user:'.$doer->id, 'due_days' => 2],
    ]);

    actAsSchool($this->school, $doer);
    $this->actingAs($doer);
    Livewire::test(Home::class)->assertSee('data-waiting', false)->assertSee('Twój krok w obiegu')->assertSee('Opinia testowa: Pismo');

    actAsSchool($this->school, $owner);
    $this->actingAs($owner);
    Livewire::test(Home::class)->assertDontSee('data-waiting', false);

    FlowStep::query()->where('flow_id', $flow->id)->update(['started_at' => now()->subDays(5)]);
    Livewire::test(Home::class)->assertSee('Obieg utknął')->assertSee($doer->name);
});

it('hides the announcements box when there is nothing to show', function () {
    $teacher = userWithRole(Role::Teacher);
    actAsSchool($this->school, $teacher);
    $this->actingAs($teacher);
    Livewire::test(Home::class)->assertDontSee('data-home-announcements', false)->assertDontSee('data-my-projects', false);
});
