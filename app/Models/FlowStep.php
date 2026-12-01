<?php

namespace App\Models;

use App\Domain\Communication\Audience;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One step of a flow: who does it (user:ID, group:ID or role:NAME), what
 * to tick off and how many days they have. When its stage starts it gets
 * a task, and finishing that task finishes the step.
 */
class FlowStep extends Model
{
    public const STATUSES = ['waiting', 'active', 'done', 'skipped'];

    protected $fillable = [
        'flow_id', 'stage', 'position', 'name', 'instructions', 'assignee', 'due_days', 'checklist',
        'status', 'task_id', 'started_at', 'completed_at', 'completed_by',
    ];

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'stage' => 'integer',
            'position' => 'integer',
            'due_days' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(FlowFile::class, 'step_id');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['done', 'skipped'], true);
    }

    /**
     * Assignee keys that mean this person in the school: themselves, every
     * group they belong to (private ones too) and the roles they hold there.
     *
     * @return list<string>
     */
    public static function keysFor(User $user, int $schoolId): array
    {
        $groups = DB::table('group_user')->join('groups', 'groups.id', '=', 'group_user.group_id')
            ->where('group_user.user_id', $user->id)->where('groups.school_id', $schoolId)->whereNull('groups.deleted_at')
            ->pluck('groups.id')->map(fn ($id) => 'group:'.$id);
        $roles = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', 'user')->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.school_id', $schoolId)
            ->pluck('roles.name')->map(fn ($r) => 'role:'.$r);

        return collect(['user:'.$user->id])->merge($groups)->merge($roles)->values()->all();
    }

    /** People this step is for (active members of the school). @return Collection<int, int> */
    public function recipientIds(School $school): Collection
    {
        return Audience::fromKeys([$this->assignee])->resolve($school);
    }

    public function assigneeLabel(): string
    {
        [$type, $id] = array_pad(explode(':', $this->assignee, 2), 2, null);

        return match ($type) {
            'user' => User::query()->find($id)?->name ?? __('(usunięta osoba)'),
            // A private group's name only for its members (the scope hides it from others).
            'group' => Group::query()->find($id)?->name
                ?? (Group::query()->withoutGlobalScope('private')->whereKey($id)->exists() ? __('grupa prywatna') : __('(usunięta grupa)')),
            'role' => Role::tryFrom((string) $id)?->label() ?? (string) $id,
            default => $this->assignee,
        };
    }

    public function assigneeIcon(): string
    {
        return match (strtok($this->assignee, ':')) {
            'group' => 'user-group',
            'role' => 'identification',
            default => 'user',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'active' => __('W toku'),
            'done' => __('Zrobione'),
            'skipped' => __('Pominięte'),
            default => __('Czeka'),
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'active' => 'sky',
            'done' => 'green',
            'skipped' => 'zinc',
            default => 'zinc',
        };
    }

    public function dueAt(): ?Carbon
    {
        return $this->started_at && $this->due_days ? $this->started_at->copy()->addDays($this->due_days)->setTime(23, 59) : null;
    }
}
