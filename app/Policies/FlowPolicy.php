<?php

namespace App\Policies;

use App\Models\Flow;
use App\Models\FlowStep;
use App\Models\User;
use App\Support\CurrentSchool;

/**
 * A flow belongs to its owner and the people its steps are for. Nobody
 * else sees it — not management either: a psychologist's opinion for the
 * counselling centre is between the people who prepare it.
 */
class FlowPolicy
{
    public function create(User $actor): bool
    {
        return app(CurrentSchool::class)->id() !== null;
    }

    public function view(User $actor, Flow $flow): bool
    {
        return $this->activeIn($actor, $flow) && ($flow->owner_id === $actor->id || $this->participates($actor, $flow));
    }

    /** Add or skip steps, cancel: the owner only. */
    public function manage(User $actor, Flow $flow): bool
    {
        return $flow->owner_id === $actor->id && $this->activeIn($actor, $flow);
    }

    /** Leaving or being suspended in the school ends access to its flows. */
    private function activeIn(User $actor, Flow $flow): bool
    {
        return $actor->schools()->wherePivot('status', 'active')->whereKey($flow->school_id)->exists();
    }

    /** Add a file (a new version of a document): owner and participants of an open flow. */
    public function upload(User $actor, Flow $flow): bool
    {
        return $flow->isOpen() && $this->view($actor, $flow);
    }

    private function participates(User $actor, Flow $flow): bool
    {
        return FlowStep::query()->where('flow_id', $flow->id)->whereIn('assignee', FlowStep::keysFor($actor, $flow->school_id))->exists();
    }
}
