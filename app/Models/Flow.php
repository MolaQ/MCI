<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Obieg dokumentów: multi-stage work led by its owner (docs/ARCHITECTURE.md
 * "Step 9B"). Steps of one stage run in parallel; the next stage starts
 * when every step of the current one is done or skipped. Only the owner
 * and the people a step is for can see it — management has no oversight.
 */
class Flow extends Model
{
    use SoftDeletes;

    public const STATUSES = ['in_progress', 'completed', 'cancelled'];

    protected $fillable = ['school_id', 'template_id', 'event_id', 'owner_id', 'title', 'description', 'status', 'current_stage', 'completed_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'current_stage' => 'integer'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FlowTemplate::class, 'template_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(FlowStep::class)->orderBy('stage')->orderBy('position')->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(FlowFile::class)->orderBy('document')->orderByDesc('version');
    }

    public function isOpen(): bool
    {
        return $this->status === 'in_progress';
    }

    public function stageCount(): int
    {
        return (int) ($this->relationLoaded('steps') ? $this->steps->max('stage') : $this->steps()->max('stage'));
    }

    /** @return array{done: int, total: int} */
    public function progress(): array
    {
        $steps = $this->relationLoaded('steps') ? $this->steps : $this->steps()->get();

        return ['done' => $steps->whereIn('status', ['done', 'skipped'])->count(), 'total' => $steps->count()];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'completed' => __('Zakończony'),
            'cancelled' => __('Anulowany'),
            default => __('W toku'),
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'completed' => 'green',
            'cancelled' => 'zinc',
            default => 'sky',
        };
    }

    /** Flows where this person does (or did) a step — not only the ones they lead. */
    public function scopeParticipatedBy(Builder $query, User $user, int $schoolId): void
    {
        $query->whereHas('steps', fn ($s) => $s->whereIn('assignee', FlowStep::keysFor($user, $schoolId)));
    }

    /** Owner or participant: the only people who see a flow. */
    public function scopeVisibleTo(Builder $query, User $user, int $schoolId): void
    {
        $query->where('flows.school_id', $schoolId)
            ->where(fn ($w) => $w->where('flows.owner_id', $user->id)
                ->orWhereHas('steps', fn ($s) => $s->whereIn('assignee', FlowStep::keysFor($user, $schoolId))));
    }
}
