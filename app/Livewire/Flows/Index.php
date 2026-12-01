<?php

namespace App\Livewire\Flows;

use App\Models\Flow;
use App\Models\FlowStep;
use App\Support\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Moje obiegi: what waits for me, what I lead, what I take part in and
 * what has ended. Only the flows I own or have a step in are listed.
 */
#[Title('Obiegi dokumentów')]
class Index extends Component
{
    public const VIEWS = ['waiting', 'leading', 'taking_part', 'ended'];

    #[Url(as: 'widok', except: 'waiting')]
    public string $view = 'waiting';

    public function mount(): void
    {
        if (! request()->has('widok') && $this->counts['waiting'] === 0) {
            $this->view = $this->counts['leading'] > 0 ? 'leading' : 'taking_part';
        }
    }

    public function setView(string $view): void
    {
        abort_unless(in_array($view, self::VIEWS, true), 422);
        $this->view = $view;
    }

    private function keys(): array
    {
        return once(fn () => FlowStep::keysFor(Auth::user(), app(CurrentSchool::class)->id()));
    }

    private function base(string $view): Builder
    {
        $user = Auth::user();
        $school = app(CurrentSchool::class)->id();
        $q = Flow::query()->where('flows.school_id', $school);

        return match ($view) {
            'waiting' => $q->where('status', 'in_progress')->whereHas('steps', fn ($s) => $s->where('status', 'active')->whereIn('assignee', $this->keys())),
            'leading' => $q->where('status', 'in_progress')->where('owner_id', $user->id),
            'taking_part' => $q->where('status', 'in_progress')->where('owner_id', '!=', $user->id)->whereHas('steps', fn ($s) => $s->whereIn('assignee', $this->keys())),
            default => $q->where('status', '!=', 'in_progress')->visibleTo($user, $school),
        };
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        return collect(self::VIEWS)->mapWithKeys(fn ($v) => [$v => $v === 'ended' ? 0 : $this->base($v)->count()])->all();
    }

    #[Computed]
    public function flows()
    {
        return $this->base($this->view)
            ->with(['owner:id,first_name,last_name', 'steps', 'event:id,title'])
            ->latest('updated_at')->limit(100)->get();
    }

    public function render()
    {
        return view('livewire.flows.index', ['myKeys' => $this->keys()]);
    }
}
