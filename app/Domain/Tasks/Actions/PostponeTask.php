<?php

namespace App\Domain\Tasks\Actions;

use App\Models\Task;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Moves an open task to another day from the plan of the day, keeping its
 * time of day. Only people who may edit the task change its deadline (for
 * a task from someone else, that someone decides).
 */
class PostponeTask
{
    public function handle(User $actor, Task $task, CarbonImmutable $day): Task
    {
        if (Gate::forUser($actor)->denies('update', $task)) {
            throw new AuthorizationException(__('Termin tego zadania może zmienić tylko jego autor.'));
        }
        if (! $task->status->isOpen()) {
            throw ValidationException::withMessages(['due' => __('To zadanie jest już zamknięte.')]);
        }
        if ($day->startOfDay()->lessThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['due' => __('Wybierz dzisiejszy lub późniejszy dzień.')]);
        }

        $time = $task->due_at?->format('H:i:s') ?? '23:59:00';
        $before = $task->due_at?->toIso8601String();
        $task->forceFill([
            'due_at' => CarbonImmutable::parse($day->toDateString().' '.$time, config('app.timezone')),
            'all_day' => $task->due_at ? $task->all_day : true,
        ])->save();

        if (! $task->isConfidential()) {
            Audit::log('task.postponed', $task, ['title' => $task->title, 'from' => $before, 'to' => $task->due_at->toIso8601String()], $actor, $task->school_id);
        }

        return $task;
    }
}
