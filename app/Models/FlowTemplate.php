<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A reusable plan of a document flow. Anyone in the school may write one;
 * a shared template is offered to everybody, a private one to its author.
 * Steps: list of {stage, name, instructions, assignee, due_days, checklist}.
 */
class FlowTemplate extends Model
{
    use SoftDeletes;

    protected $fillable = ['school_id', 'created_by', 'name', 'description', 'steps', 'is_shared'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'is_shared' => 'boolean'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Templates this person may use in the school: shared ones and their own; their own first. */
    public function scopeUsableBy(Builder $query, User $user, int $schoolId): void
    {
        $query->where('flow_templates.school_id', $schoolId)
            ->where(fn ($w) => $w->where('is_shared', true)->orWhere('created_by', $user->id))
            ->orderByRaw('case when created_by = ? then 0 else 1 end', [$user->id])
            ->orderBy('name');
    }

    public function stageCount(): int
    {
        return (int) collect($this->steps)->max('stage');
    }
}
