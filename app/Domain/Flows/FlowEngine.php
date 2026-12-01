<?php

namespace App\Domain\Flows;

use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Jobs\NotifyTask;
use App\Models\Event;
use App\Models\Flow;
use App\Models\FlowStep;
use App\Models\FlowTemplate;
use App\Models\Group;
use App\Models\School;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Runs document flows (Step 9B). A flow is a list of steps grouped in
 * stages: every step of the lowest unfinished stage is active at once,
 * and each active step is a task for its person, group or role, so it
 * shows up in their To-Do, calendar and reminders. Finishing (or the
 * owner skipping) the last open step of a stage starts the next one;
 * after the last stage the flow is complete and the owner hears so.
 *
 * Flows are confidential to their owner and participants: nothing is
 * written to the school journal beyond the fact that a flow exists.
 */
class FlowEngine
{
    /**
     * @param  array{title: string, description?: ?string, event_id?: ?int, template_id?: ?int}  $data
     * @param  list<array{stage: int, name: string, instructions?: ?string, assignee: string, due_days?: ?int, checklist?: list<string>}>  $steps
     */
    public function create(User $owner, School $school, array $data, array $steps): Flow
    {
        $steps = $this->normalizeSteps($school, $owner, $steps);
        if (! empty($data['event_id'])) {
            $event = Event::query()->whereKey($data['event_id'])->where('school_id', $school->id)->first();
            if (! $event || Gate::forUser($owner)->denies('view', $event)) {
                throw ValidationException::withMessages(['event_id' => __('Nie możesz powiązać obiegu z tym wydarzeniem.')]);
            }
        }
        if (! empty($data['template_id']) && ! FlowTemplate::query()->whereKey($data['template_id'])->usableBy($owner, $school->id)->exists()) {
            $data['template_id'] = null;
        }

        return DB::transaction(function () use ($owner, $school, $data, $steps) {
            $flow = Flow::query()->create([
                'school_id' => $school->id,
                'owner_id' => $owner->id,
                'title' => $data['title'],
                'description' => ($data['description'] ?? null) ?: null,
                'event_id' => $data['event_id'] ?? null,
                'template_id' => $data['template_id'] ?? null,
                'status' => 'in_progress',
            ]);
            foreach ($steps as $i => $step) {
                $flow->steps()->create($step + ['position' => $i, 'status' => 'waiting']);
            }
            $this->advance($flow->fresh(), $owner);

            return $flow->fresh();
        });
    }

    /** Owner adds a step to a running flow (to the current or a later stage). */
    public function addStep(User $actor, Flow $flow, array $step): FlowStep
    {
        $this->assertOwner($actor, $flow);
        [$step] = $this->normalizeSteps($flow->school, $actor, [$step]);
        if ($step['stage'] < $flow->current_stage) {
            $step['stage'] = $flow->current_stage;
        }

        return DB::transaction(function () use ($actor, $flow, $step) {
            $flow = $this->lock($flow);
            if (! $flow->isOpen()) {
                throw ValidationException::withMessages(['steps.0.name' => __('Obieg jest już zakończony.')]);
            }
            $step['stage'] = max($step['stage'], $flow->current_stage);
            $created = $flow->steps()->create($step + ['position' => (int) $flow->steps()->max('position') + 1, 'status' => 'waiting']);
            if ($created->stage === $flow->current_stage) {
                $this->startStep($created, $actor);
            }

            return $created;
        });
    }

    /** Owner marks a step as not needed; its task is cancelled and the flow moves on. */
    public function skip(User $actor, FlowStep $step): void
    {
        $this->assertOwner($actor, $step->flow);

        DB::transaction(function () use ($actor, $step) {
            $flow = $this->lock($step->flow);
            $step = $step->fresh();
            if (! $flow->isOpen() || $step->isFinished()) {
                return;
            }
            $this->finish($step, 'skipped', $actor);
            $this->closeTask($step, TaskStatus::Cancelled, $actor);
            $this->advance($flow, $actor);
        });
    }

    /** Owner stops the flow; open tasks are cancelled. */
    public function cancel(User $actor, Flow $flow): void
    {
        $this->assertOwner($actor, $flow);

        DB::transaction(function () use ($actor, $flow) {
            $flow = $this->lock($flow);
            if (! $flow->isOpen()) {
                return;
            }
            $flow->update(['status' => 'cancelled', 'completed_at' => now()]);
            foreach ($flow->steps()->whereIn('status', ['waiting', 'active'])->get() as $step) {
                $step->update(['status' => 'skipped']);
                $this->closeTask($step, TaskStatus::Cancelled, $actor);
            }
        });
    }

    /** Called by Task::updated for a task that belongs to a step. */
    public function taskStatusChanged(Task $task): void
    {
        $flowId = FlowStep::query()->whereKey($task->flow_step_id)->value('flow_id');
        if (! $flowId) {
            return;
        }
        $actor = $task->completed_by ? User::query()->find($task->completed_by) : null;

        // One flow at a time: parallel steps finishing together must not
        // both start the next stage.
        DB::transaction(function () use ($task, $flowId, $actor) {
            $flow = $this->lock(Flow::query()->findOrFail($flowId));
            $step = FlowStep::query()->find($task->flow_step_id);
            if (! $step || ! $flow->isOpen() || $step->task_id !== $task->id) {
                return;
            }

            match ($task->status) {
                TaskStatus::Done => $step->isFinished() ?: $this->finish($step, 'done', $actor),
                TaskStatus::Cancelled => $step->isFinished() ?: $this->finish($step, 'skipped', $actor),
                // Reopened before the stage moved on (mayReopen() refuses later ones).
                default => $step->isFinished() && $step->stage === $flow->current_stage
                    ? $step->update(['status' => 'active', 'completed_at' => null, 'completed_by' => null]) : null,
            };

            $this->advance($flow, $actor);
        });
    }

    /**
     * A finished step's task may be reopened only while its flow is still
     * on that step's stage; afterwards the flow has moved on without it.
     */
    public function mayReopen(Task $task): bool
    {
        $step = FlowStep::query()->with('flow')->find($task->flow_step_id);

        return ! $step || ($step->flow?->isOpen() && $step->stage === $step->flow->current_stage && $step->task_id === $task->id);
    }

    private function lock(Flow $flow): Flow
    {
        return Flow::query()->whereKey($flow->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Starts the lowest stage that still has waiting steps once nothing
     * of the current stage is open; completes the flow after the last one.
     */
    public function advance(Flow $flow, ?User $actor = null): void
    {
        if (! $flow->isOpen()) {
            return;
        }
        $steps = $flow->steps()->get();
        if ($steps->where('status', 'active')->isNotEmpty()) {
            return;
        }

        $next = $steps->where('status', 'waiting')->min('stage');
        if ($next === null) {
            $flow->update(['status' => 'completed', 'completed_at' => now()]);
            $this->notifyOwner($flow, $actor);

            return;
        }

        $flow->update(['current_stage' => $next]);
        foreach ($steps->where('status', 'waiting')->where('stage', $next) as $step) {
            $this->startStep($step, $actor);
        }
    }

    private function startStep(FlowStep $step, ?User $actor): void
    {
        $flow = $step->flow;
        $school = $flow->school;
        $dueAt = $step->due_days ? now()->addDays($step->due_days)->setTime(23, 59) : null;

        $task = Task::query()->create([
            'school_id' => $flow->school_id,
            'created_by' => $flow->owner_id,
            'flow_step_id' => $step->id,
            'event_id' => $flow->event_id,
            'title' => mb_substr($flow->title.': '.$step->name, 0, 200),
            // Task descriptions are rendered as HTML: escape the plain text.
            'description' => '<p>'.nl2br(e($step->instructions ?: __('Krok obiegu „:flow”. Gdy skończysz, oznacz zadanie jako zrobione — obieg przejdzie dalej.', ['flow' => $flow->title])), false).'</p>',
            'is_personal' => false,
            'priority' => TaskPriority::Normal,
            'status' => TaskStatus::Todo,
            'due_at' => $dueAt,
            'all_day' => $dueAt !== null,
        ]);

        [$type, $id] = explode(':', $step->assignee, 2);
        TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $type === 'user' ? (int) $id : null,
            'group_id' => $type === 'group' ? (int) $id : null,
            'role' => $type === 'role' ? $id : null,
            'assigned_by' => $flow->owner_id,
            'assigned_at' => now(),
        ]);
        foreach (array_values($step->checklist ?? []) as $i => $body) {
            $task->checklist()->create(['body' => $body, 'position' => $i]);
        }

        $step->update(['status' => 'active', 'task_id' => $task->id, 'started_at' => now()]);

        $ids = $step->recipientIds($school)->reject(fn ($id) => $id === $actor?->id)->values()->all();
        if ($ids) {
            NotifyTask::dispatch($task->id, $ids, 'assigned', $flow->owner_id)->afterCommit();
        }
    }

    private function finish(FlowStep $step, string $status, ?User $actor): void
    {
        $step->update(['status' => $status, 'completed_at' => now(), 'completed_by' => $actor?->id]);
    }

    private function closeTask(FlowStep $step, TaskStatus $status, User $actor): void
    {
        $task = $step->task_id ? Task::query()->find($step->task_id) : null;
        if ($task && $task->status->isOpen()) {
            // Quietly: the flow already knows, so the observer must not run again.
            Task::withoutEvents(fn () => $task->forceFill(['status' => $status, 'completed_at' => null, 'completed_by' => null])->save());
        }
    }

    private function notifyOwner(Flow $flow, ?User $actor): void
    {
        $last = $flow->steps()->whereNotNull('task_id')->latest('completed_at')->value('task_id');
        if ($last && $flow->owner_id && $flow->owner_id !== $actor?->id) {
            NotifyTask::dispatch($last, [$flow->owner_id], 'completed', $actor?->id)->afterCommit();
        }
    }

    private function assertOwner(User $actor, Flow $flow): void
    {
        if ($flow->owner_id !== $actor->id) {
            throw new AuthorizationException(__('Obiegiem kieruje tylko osoba, która go prowadzi.'));
        }
    }

    /**
     * Validates step rows and the people / groups / roles they name. A
     * template may leave "who" empty: it is chosen when the flow starts.
     *
     * @return list<array<string, mixed>>
     */
    public function normalizeSteps(School $school, User $owner, array $steps, bool $template = false): array
    {
        $out = [];
        foreach (array_values($steps) as $i => $step) {
            $name = trim((string) ($step['name'] ?? ''));
            $assignee = (string) ($step['assignee'] ?? '');
            if ($name === '') {
                throw ValidationException::withMessages(["steps.{$i}.name" => __('Podaj nazwę kroku :n.', ['n' => $i + 1])]);
            }
            if (! ($template && $assignee === '') && ! $this->assigneeAllowed($school, $owner, $assignee)) {
                throw ValidationException::withMessages(["steps.{$i}.assignee" => __('Wybierz, kto wykonuje krok „:name”.', ['name' => $name])]);
            }
            $checklist = collect(is_array($step['checklist'] ?? null) ? $step['checklist'] : preg_split('/\R/', (string) ($step['checklist'] ?? '')))
                ->map(fn ($l) => mb_substr(trim((string) $l), 0, 200))->filter()->values()->take(30)->all();
            $due = $step['due_days'] ?? null;
            $out[] = [
                'stage' => max(1, min(50, (int) ($step['stage'] ?? 1))),
                'name' => mb_substr($name, 0, 150),
                'instructions' => mb_substr(trim((string) ($step['instructions'] ?? '')), 0, 2000) ?: null,
                'assignee' => $assignee,
                'due_days' => $due === null || $due === '' ? null : max(0, min(365, (int) $due)),
                'checklist' => $checklist ?: null,
            ];
        }
        if ($out === []) {
            throw ValidationException::withMessages(['steps' => __('Obieg potrzebuje co najmniej jednego kroku.')]);
        }

        return $out;
    }

    /**
     * Choices for "who does this step": active people, the groups the
     * current user can see (their private ones marked) and staff roles.
     *
     * @return array<string, array<string, string>>
     */
    public function assigneeOptions(School $school): array
    {
        return [
            __('Osoby') => $school->users()->wherePivot('status', 'active')->orderBy('last_name')->orderBy('first_name')->get(['users.id', 'first_name', 'last_name'])
                ->mapWithKeys(fn ($u) => ['user:'.$u->id => $u->name])->all(),
            __('Grupy') => Group::query()->where('school_id', $school->id)->orderBy('name')->get(['id', 'name', 'is_private'])
                ->mapWithKeys(fn ($g) => ['group:'.$g->id => $g->name.($g->is_private ? ' 🔒' : '')])->all(),
            __('Role (każda osoba z rolą)') => collect(Role::cases())->reject(fn ($r) => $r === Role::Student)
                ->mapWithKeys(fn ($r) => ['role:'.$r->value => $r->label()])->all(),
        ];
    }

    /** A person active in the school, a group of the school the owner may see, or a role. */
    public function assigneeAllowed(School $school, User $owner, string $key): bool
    {
        if (! preg_match('/^(user|group|role):([a-z0-9_]+)$/', $key, $m)) {
            return false;
        }

        return match ($m[1]) {
            'user' => ctype_digit($m[2]) && $school->users()->whereKey((int) $m[2])->wherePivot('status', 'active')->exists(),
            'group' => ctype_digit($m[2]) && Group::query()->withoutGlobalScope('private')->whereKey((int) $m[2])->where('school_id', $school->id)
                ->where(fn ($q) => $q->where('is_private', false)->orWhereHas('members', fn ($u) => $u->whereKey($owner->id)))->exists(),
            'role' => Role::tryFrom($m[2]) !== null,
        };
    }
}
