<?php

namespace App\Livewire\Events;

use App\Enums\AudienceTargetType;
use App\Enums\Feature;
use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\Flow;
use App\Models\Group;
use App\Models\User;
use App\Support\Features;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $eventId;

    public function mount(Event $event): void
    {
        $this->authorize('view', $event);
        $this->eventId = $event->id;
    }

    public function render()
    {
        $event = Event::query()->with(['school', 'owner', 'cover', 'audience', 'organizers'])->findOrFail($this->eventId);
        $this->authorize('view', $event);
        $user = Auth::user();

        // Messages about this event that this person may read: received or written by them.
        $announcements = Announcement::query()->live()->where('event_id', $event->id)
            ->where(fn ($q) => $q->where('author_id', $user->id)
                ->orWhereIn('id', $user->announcements()->select('announcements.id')))
            ->latest('published_at')->limit(10)->get();

        $flowsOn = app(Features::class)->enabled(Feature::Flows);
        $flows = $flowsOn ? Flow::query()->where('event_id', $event->id)->visibleTo($user, $event->school_id)
            ->with('steps')->latest()->get() : collect();

        return view('livewire.events.show', [
            'event' => $event,
            'flows' => $flows,
            'canPlan' => $flowsOn && ($user->can('update', $event) || $event->organizers->contains('id', $user->id)),
            'audienceLabels' => $this->audienceLabels($event),
            'announcements' => $announcements,
        ])->title($event->title);
    }

    /** @return list<string> */
    private function audienceLabels(Event $event): array
    {
        if ($event->audience->isEmpty()) {
            return [__('Cała szkoła')];
        }
        $groups = Group::query()->whereKey($event->audience->where('target_type', AudienceTargetType::Group)->pluck('target_id'))->pluck('name', 'id');
        $users = User::query()->whereKey($event->audience->where('target_type', AudienceTargetType::User)->pluck('target_id'))->get()->keyBy('id');

        return $event->audience->map(fn ($t) => match ($t->target_type) {
            AudienceTargetType::Everyone => __('Cała szkoła'),
            AudienceTargetType::Role => Role::tryFrom((string) $t->target_id)?->label() ?? (string) $t->target_id,
            AudienceTargetType::Group => ($groups[(int) $t->target_id] ?? '#'.$t->target_id).($t->include_subgroups ? ' '.__('(z podgrupami)') : ''),
            AudienceTargetType::User => $users->get((int) $t->target_id)?->name ?? __('osoba'),
        })->values()->all();
    }
}
