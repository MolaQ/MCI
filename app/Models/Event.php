<?php

namespace App\Models;

use App\Casts\AsTaxonomyTerm;
use App\Enums\AudienceTargetType;
use App\Enums\ContentVisibility;
use App\Enums\Feature;
use App\Support\Features;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A dated event. Step 3 ships the core (visibility, category, time, place);
 * stages, tasks and members are added by the Project Manager step.
 *
 * @property ContentVisibility $visibility
 * @property TaxonomyTerm $category
 */
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, SoftDeletes;

    /** Fields that may ever leave the building (public pages, iCal, TV). */
    public const PUBLIC_COLUMNS = ['id', 'school_id', 'title', 'public_description', 'category', 'starts_at', 'ends_at', 'all_day', 'location', 'visibility', 'status', 'cover_media_id'];

    protected $fillable = [
        'school_id', 'owner_id', 'title', 'description', 'public_description', 'category',
        'starts_at', 'ends_at', 'all_day', 'location', 'visibility', 'status',
    ];

    protected function casts(): array
    {
        return [
            'visibility' => ContentVisibility::class,
            'category' => AsTaxonomyTerm::class.':event_category',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'all_day' => 'boolean',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Who the event is for (same rows as an announcement's audience). None = the whole school (older events). */
    public function audience(): MorphMany
    {
        return $this->morphMany(AudienceTarget::class, 'owner');
    }

    /** People who run the event; it is always "theirs". */
    public function organizers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_organizers');
    }

    /** Short messages about this event (changes, reminders). */
    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }

    /**
     * Events that concern this person ("Moje"): they own or organise it, or
     * its audience reaches them (whole school, their role in the event's
     * school, one of their groups, a parent group sent "with subgroups", or
     * them by name). Events without an audience predate audiences and count
     * as the whole school. Combine with visibleTo() for access.
     */
    public function scopeConcerning(Builder $query, User $user): void
    {
        $groups = $user->groups()->get(['groups.id', 'groups.parent_id']);
        $groupIds = $groups->pluck('id')->map(fn ($id) => (string) $id)->all();
        $ancestors = [];
        $frontier = $groups->pluck('parent_id')->filter()->unique()->all();
        while ($frontier) {
            $frontier = array_values(array_diff($frontier, $ancestors));
            $ancestors = array_merge($ancestors, $frontier);
            $frontier = $frontier ? Group::query()->whereKey($frontier)->whereNotNull('parent_id')->pluck('parent_id')->all() : [];
        }
        $ancestors = array_map('strval', $ancestors);

        $query->where(function (Builder $w) use ($user, $groupIds, $ancestors) {
            $w->where('events.owner_id', $user->id)
                ->orWhereExists(fn (QueryBuilder $q) => $q->from('event_organizers as eo')->whereColumn('eo.event_id', 'events.id')->where('eo.user_id', $user->id))
                ->orWhereNotExists(fn (QueryBuilder $q) => $q->from('audience_targets as at0')->where('at0.owner_type', 'event')->whereColumn('at0.owner_id', 'events.id'))
                ->orWhereExists(fn (QueryBuilder $q) => $q->from('audience_targets as at')
                    ->where('at.owner_type', 'event')->whereColumn('at.owner_id', 'events.id')
                    ->where(fn (QueryBuilder $t) => $t
                        ->where('at.target_type', AudienceTargetType::Everyone->value)
                        ->orWhere(fn ($u) => $u->where('at.target_type', AudienceTargetType::User->value)->where('at.target_id', (string) $user->id))
                        ->when($groupIds, fn ($g) => $g->orWhere(fn ($u) => $u->where('at.target_type', AudienceTargetType::Group->value)->whereIn('at.target_id', $groupIds)))
                        ->when($ancestors, fn ($g) => $g->orWhere(fn ($u) => $u->where('at.target_type', AudienceTargetType::Group->value)->where('at.include_subgroups', true)->whereIn('at.target_id', $ancestors)))
                        ->orWhere(fn ($r) => $r->where('at.target_type', AudienceTargetType::Role->value)
                            ->whereExists(fn (QueryBuilder $m) => $m->from('model_has_roles as mhr')
                                ->join('roles', 'roles.id', '=', 'mhr.role_id')
                                ->where('mhr.model_type', 'user')->where('mhr.model_id', $user->id)
                                ->whereColumn('mhr.school_id', 'events.school_id')
                                ->whereColumn('roles.name', 'at.target_id')))));
        });
    }

    /**
     * Public, not cancelled, owned by an active listed school. Selects only
     * PUBLIC_COLUMNS so internal fields can never reach a public view.
     */
    public function scopePubliclyVisible(Builder $query): void
    {
        $query->select(array_map(fn ($c) => 'events.'.$c, self::PUBLIC_COLUMNS))
            ->where('events.visibility', ContentVisibility::Public->value)
            ->where('events.status', '!=', 'cancelled')
            ->whereHas('school', fn ($s) => $s->where('is_active', true)->where('is_listed', true))
            ->whereNotIn('events.school_id', app(Features::class)->schoolsWithout(Feature::PublicEvents)->merge(app(Features::class)->schoolsWithout(Feature::PublicFront)));
    }

    /**
     * What a logged-in user may see: public, inter-school (if they belong to
     * any active school) and their own schools' school-only events.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $schoolIds = $user->schools()->wherePivot('status', 'active')->where('schools.is_active', true)->pluck('schools.id');

        $query->where(function (Builder $q) use ($schoolIds) {
            $q->where('visibility', ContentVisibility::Public->value)
                ->when($schoolIds->isNotEmpty(), fn ($q) => $q
                    ->orWhere('visibility', ContentVisibility::InterSchool->value)
                    ->orWhere(fn ($q) => $q->where('visibility', ContentVisibility::SchoolOnly->value)->whereIn('school_id', $schoolIds)));
        });
    }

    public function scopeUpcoming(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('starts_at', '>=', now()->startOfDay())->orWhere('ends_at', '>=', now()));
    }

    public function isPublic(): bool
    {
        return $this->visibility === ContentVisibility::Public;
    }

    public function timeLabel(): string
    {
        $start = $this->starts_at;
        $end = $this->ends_at;

        if ($this->all_day) {
            return $end && ! $end->isSameDay($start)
                ? $start->translatedFormat('j M').' – '.$end->translatedFormat('j M Y')
                : $start->translatedFormat('j F Y');
        }

        $label = $start->translatedFormat('j F Y, H:i');
        if ($end) {
            $label .= ' – '.($end->isSameDay($start) ? $end->format('H:i') : $end->translatedFormat('j F, H:i'));
        }

        return $label;
    }
}
