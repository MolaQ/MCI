<?php

namespace App\Livewire\Publicly;

use App\Domain\Calendar\Agenda;
use App\Domain\Tasks\Actions\ChangeTaskStatus;
use App\Domain\Tasks\Actions\PostponeTask;
use App\Enums\AnnouncementPriority;
use App\Enums\Feature;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Enums\TaxonomyKind;
use App\Enums\WorkflowStatus;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\FlowStep;
use App\Models\Project;
use App\Models\School;
use App\Models\Task;
use App\Models\TaxonomyTerm;
use App\Models\WorkflowRequest;
use App\Support\CurrentSchool;
use App\Support\Features;
use App\Support\Mentions;
use App\Support\RichText;
use App\Support\Taxonomy;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Public front for guests, an information centre: identity + live summary,
 * one row of filters (school, category, time), public announcements first,
 * then a grid of public events and the school directory with a preview.
 * With a single school the front is that school's page from the start.
 * Every query goes through a "publiclyVisible"/"publiclyListed" scope.
 *
 * Signed-in people see the same front plus what is meant for them: their
 * day (events, tasks, decisions, milestones) in the agenda, and only their
 * own items, as numbered dots, in the month calendar.
 */
#[Layout('layouts::public')]
#[Title('Portal szkół')]
class Home extends Component
{
    /** 1 featured + 6 tiles fill two rows of three. */
    private const PAGE = 7;

    #[Url(as: 'szkola', except: '')]
    public string $school = '';

    #[Url(as: 'kategoria', except: '')]
    public string $category = '';

    #[Url(as: 'kiedy', except: 'upcoming')]
    public string $when = 'upcoming';

    #[Url(as: 'miesiac', except: '')]
    public string $month = '';

    /** Signed in: "personal" (what concerns me) or "school" (everything at school); '' = my default. */
    #[Url(as: 'widok', except: '')]
    public string $view = '';

    public int $limit = self::PAGE;

    public string $code = '';

    public ?string $preview = null;

    /** @return array<string, string> */
    public static function timeframes(): array
    {
        return ['upcoming' => __('Nadchodzące'), 'week' => __('Ten tydzień'), 'month' => __('Ten miesiąc')];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['school', 'category', 'when'], true)) {
            $this->limit = self::PAGE;
        }
        if ($property === 'month' && Agenda::month($this->month)->format('Y-m') !== $this->month) {
            $this->month = '';
        }
    }

    public function setFilter(string $filter, string $value): void
    {
        abort_unless(in_array($filter, ['school', 'category', 'when'], true), 422);
        if ($filter === 'when' && ! array_key_exists($value, self::timeframes())) {
            $value = 'upcoming';
        }
        $this->{$filter} = $value;
        $this->limit = self::PAGE;
    }

    public function resetFilters(): void
    {
        $this->reset('school', 'category', 'when', 'limit', 'month');
    }

    public function shiftMonth(int $by): void
    {
        $this->month = $by === 0 ? '' : Agenda::month($this->month)->addMonths(max(-12, min(12, $by)))->format('Y-m');
        if ($this->month === now()->format('Y-m')) {
            $this->month = '';
        }
    }

    /** Signed-in view: the chosen one, else the person's / school's / site default. */
    #[Computed]
    public function mode(): string
    {
        return in_array($this->view, Agenda::MODES, true) ? $this->view : Agenda::defaultMode(Auth::user(), $this->mySchool);
    }

    /** Switch "Moje / Szkoła"; the choice is remembered as the person's default. */
    public function setView(string $mode): void
    {
        abort_unless(Auth::check() && in_array($mode, Agenda::MODES, true), 422);
        $user = Auth::user();
        $prefs = $user->notification_prefs ?? [];
        $prefs['calendar'] = $mode;
        $user->forceFill(['notification_prefs' => $prefs])->save();
        $this->view = '';
        unset($this->mode, $this->today, $this->monthDays);
    }

    /** The signed-in person's school, when they have one: their own items come from it. */
    #[Computed]
    public function mySchool(): ?School
    {
        return Auth::check() ? app(CurrentSchool::class)->get() : null;
    }

    /**
     * Today: public events and milestones of the chosen school (category
     * applies); signed in, also everything of the day meant for this person.
     * An item seen both ways (a public event of my school) is listed once.
     */
    #[Computed]
    public function today(): Collection
    {
        $from = now()->startOfDay();
        $to = now()->endOfDay();
        $items = app(Agenda::class)->forPublic($this->schoolId(), $from, $to, $this->category ?: null);
        if ($school = $this->mySchool) {
            $mine = app(Agenda::class)->forUser(Auth::user(), $school, $this->mode, $from, $to);
            $items = $mine->concat($items)->unique(fn ($i) => $i->identity())->values();
        }

        return collect(Agenda::byDay($items, $from, $to)[$from->toDateString()] ?? []);
    }

    /**
     * Tasks on today's plan whose day this person may change (their own or
     * ones they manage); a task from someone else keeps its deadline.
     *
     * @return list<int>
     */
    #[Computed]
    public function postponable(): array
    {
        $ids = $this->today->map->taskId()->filter()->values();

        return $ids->isEmpty() || ! Auth::check() ? [] : Task::query()->whereKey($ids)->get()
            ->filter(fn ($t) => Auth::user()->can('update', $t))->modelKeys();
    }

    public function completeTask(int $id, ChangeTaskStatus $change): void
    {
        abort_unless($this->mySchool, 403);
        $task = Task::query()->where('school_id', $this->mySchool->id)->findOrFail($id);
        $change->handle(Auth::user(), $task, TaskStatus::Done);
        $this->refreshPlan();
        Flux::toast(variant: 'success', text: __('Zrobione: :title', ['title' => $task->title]));
    }

    public function postponeTask(int $id, string $when, PostponeTask $postpone): void
    {
        abort_unless($this->mySchool, 403);
        $today = CarbonImmutable::today();
        $day = match ($when) {
            'tomorrow' => $today->addDay(),
            'day_after' => $today->addDays(2),
            'monday' => $today->next(CarbonInterface::MONDAY),
            'week' => $today->addWeek(),
            default => abort(422),
        };
        $task = Task::query()->where('school_id', $this->mySchool->id)->findOrFail($id);
        $postpone->handle(Auth::user(), $task, $day);
        $this->refreshPlan();
        Flux::toast(text: __('Przesunięto na :date.', ['date' => $day->translatedFormat('l, j M')]));
    }

    /**
     * "Czeka na Ciebie": what is held up on this person — decisions they
     * owe, their requests returned for correction, flow steps that are
     * theirs now, and flows they lead that are stuck past a deadline.
     *
     * @return Collection<int, array{icon: string, kind: string, title: string, meta: string, url: string, late: bool}>
     */
    #[Computed]
    public function waiting(): Collection
    {
        $school = $this->mySchool;
        if (! $school) {
            return collect();
        }
        $user = Auth::user();
        $on = fn (Feature $f) => app(Features::class)->enabled($f, $school);
        $out = collect();

        if ($on(Feature::Workflows)) {
            foreach (WorkflowRequest::query()->awaitingDecisionBy($user)->where('workflow_requests.school_id', $school->id)->with('requester:id,first_name,last_name')->limit(10)->get() as $r) {
                $out->push(['icon' => 'hand-raised', 'kind' => __('Twoja decyzja'), 'title' => $r->title,
                    'meta' => trim(($r->requester?->name ?? '').($r->stage_due_at ? ' · '.__('do :date', ['date' => $r->stage_due_at->translatedFormat('j M')]) : '')),
                    'url' => route('workflows.show', $r), 'late' => $r->isOverdue()]);
            }
            foreach (WorkflowRequest::query()->where('requester_id', $user->id)->where('school_id', $school->id)->where('status', WorkflowStatus::Returned->value)->limit(5)->get() as $r) {
                $out->push(['icon' => 'arrow-uturn-left', 'kind' => __('Wniosek do poprawy'), 'title' => $r->title,
                    'meta' => __('wrócił :when', ['when' => $r->updated_at->diffForHumans()]), 'url' => route('workflows.show', $r), 'late' => false]);
            }
        }

        if ($on(Feature::Flows)) {
            $mine = FlowStep::query()->where('status', 'active')->whereIn('assignee', FlowStep::keysFor($user, $school->id))
                ->whereHas('flow', fn ($f) => $f->where('school_id', $school->id)->where('status', 'in_progress'))
                ->with('flow:id,title')->limit(10)->get();
            foreach ($mine as $step) {
                $due = $step->dueAt();
                $out->push(['icon' => 'document-duplicate', 'kind' => __('Twój krok w obiegu'), 'title' => $step->flow->title.': '.$step->name,
                    'meta' => $due ? __('do :date', ['date' => $due->translatedFormat('j M')]) : __('bez terminu'),
                    'url' => route('flows.show', $step->flow_id), 'late' => $due?->isPast() ?? false]);
            }
            $stuck = FlowStep::query()->where('status', 'active')->whereNotNull('due_days')->whereNotIn('id', $mine->modelKeys())
                ->whereHas('flow', fn ($f) => $f->where('school_id', $school->id)->where('status', 'in_progress')->where('owner_id', $user->id))
                ->with('flow:id,title')->get()->filter(fn ($s) => $s->dueAt()?->isPast())->take(5);
            foreach ($stuck as $step) {
                $out->push(['icon' => 'exclamation-triangle', 'kind' => __('Obieg utknął'), 'title' => $step->flow->title.': '.$step->name,
                    'meta' => __(':who · termin minął :date', ['who' => $step->assigneeLabel(), 'date' => $step->dueAt()->translatedFormat('j M')]),
                    'url' => route('flows.show', $step->flow_id), 'late' => true]);
            }
        }

        return $out->sortByDesc('late')->values();
    }

    /** Running projects this person takes part in: quick links on the front page. */
    #[Computed]
    public function myProjects(): Collection
    {
        $school = $this->mySchool;
        if (! $school || app(Features::class)->disabled(Feature::Projects, $school)) {
            return collect();
        }

        return Project::query()->inSchools([$school->id])->involving(Auth::user())
            ->whereIn('projects.status', [ProjectStatus::InProgress->value, ProjectStatus::OnHold->value])
            ->with('milestones:id,project_id,completed_at,due_at,title')->reorder()->orderBy('projects.ends_on')->limit(6)->get();
    }

    private function refreshPlan(): void
    {
        unset($this->today, $this->monthDays, $this->postponable);
    }

    /**
     * Month grid: for guests public items; signed in, only what concerns
     * this person (their events, tasks, decisions and project milestones).
     *
     * @return array<string, Collection>
     */
    #[Computed]
    public function monthDays(): array
    {
        $grid = Agenda::monthGrid(Agenda::month($this->month));
        $from = $grid[0][0]->startOfDay();
        $to = end($grid)[6]->endOfDay();
        $items = ($school = $this->mySchool)
            ? app(Agenda::class)->forUser(Auth::user(), $school, $this->mode, $from, $to)
            : app(Agenda::class)->forPublic($this->schoolId(), $from, $to, $this->category ?: null);

        return Agenda::byDay($items, $from, $to);
    }

    /**
     * Messages that need attention now, for the signed-in person: unread
     * important / urgent ones, today's, and ones about an event happening today.
     */
    #[Computed]
    public function myAnnouncements(): Collection
    {
        $school = $this->mySchool;
        if (! $school || app(Features::class)->disabled(Feature::Announcements, $school)) {
            return collect();
        }

        return Auth::user()->announcements()->live()
            ->where('announcements.school_id', $school->id)
            ->where(fn ($q) => $q->where('announcements.published_at', '>=', now()->startOfDay())
                ->orWhere(fn ($u) => $u->whereNull('announcement_recipients.read_at')->whereIn('announcements.priority', [AnnouncementPriority::Important->value, AnnouncementPriority::Urgent->value]))
                ->orWhereIn('announcements.event_id', Event::query()->select('events.id')->where('events.school_id', $school->id)
                    ->where('events.starts_at', '<=', now()->endOfDay())
                    ->where(fn ($e) => $e->where('events.starts_at', '>=', now()->startOfDay())->orWhere('events.ends_at', '>=', now()->startOfDay()))))
            ->with('event:id,title')
            ->orderByRaw('case announcements.priority when ? then 0 when ? then 1 else 2 end', [AnnouncementPriority::Urgent->value, AnnouncementPriority::Important->value])
            ->latest('published_at')->limit(4)->get();
    }

    /** How many filters differ from the defaults (badge on the "Filtry" button). */
    public function activeFilters(): int
    {
        return (int) ($this->school !== '') + (int) ($this->category !== '') + (int) ($this->when !== 'upcoming');
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable} */
    #[Computed]
    public function window(): array
    {
        $from = CarbonImmutable::now()->startOfWeek()->subWeeks(2);

        return ['from' => $from, 'to' => $from->addWeeks(16)->endOfDay()];
    }

    #[Computed]
    public function timeline(): Collection
    {
        return app(Agenda::class)->publicProjects($this->schoolId(), $this->window['from'], $this->window['to']);
    }

    public function loadMore(): void
    {
        $this->limit = min($this->limit + 6, 61);
    }

    public function openSchool(string $slug): void
    {
        $this->preview = $this->schools->firstWhere('slug', $slug)?->slug;
        if ($this->preview) {
            unset($this->previewSchool);
            Flux::modal('school-preview')->show();
        }
    }

    #[Computed]
    public function schools(): Collection
    {
        return School::query()->publiclyListed()
            ->withCount(['offers as offers_count' => fn ($q) => $q->where('is_active', true)])
            ->withCount(['events as upcoming_count' => fn ($q) => $q->where('visibility', 'public')->where('status', '!=', 'cancelled')->upcoming()])
            ->with('logoMedia')
            ->orderBy('name')
            ->get(['id', 'name', 'short_name', 'slug', 'city', 'tagline', 'color', 'logo_path', 'logo_media_id']);
    }

    /** The only listed school, when there is exactly one: it is selected by default. */
    #[Computed]
    public function soleSchool(): ?School
    {
        return $this->schools->count() === 1 ? $this->schools->first() : null;
    }

    private function schoolId(): ?int
    {
        return $this->schools->firstWhere('slug', $this->school)?->id ?? $this->soleSchool?->id;
    }

    /** Link to the public front that does not bounce signed-in people to their dashboard. */
    public static function url(?string $fragment = null): string
    {
        return route('home', auth()->check() ? ['podglad' => 1] : []).($fragment ? '#'.$fragment : '');
    }

    /** Public, upcoming events in the chosen school and time frame (category applied separately). */
    private function baseEvents(): Builder
    {
        $schoolId = $this->schoolId();

        return Event::query()->publiclyVisible()
            ->when($schoolId, fn ($q) => $q->where('events.school_id', $schoolId))
            ->when($this->when === 'week', fn ($q) => $q->whereBetween('events.starts_at', [now()->startOfDay(), now()->endOfWeek()]))
            ->when($this->when === 'month', fn ($q) => $q->whereBetween('events.starts_at', [now()->startOfDay(), now()->endOfMonth()]))
            ->upcoming();
    }

    /**
     * Categories that actually have events for the other filters, with counts,
     * so the filter never offers an empty choice.
     *
     * @return Collection<int, array{term: TaxonomyTerm, count: int}>
     */
    #[Computed]
    public function categories(): Collection
    {
        $taxonomy = app(Taxonomy::class);

        return $this->baseEvents()->reorder()->toBase()
            ->select(['events.category', 'events.school_id'])->selectRaw('count(*) as aggregate')
            ->groupBy('events.category', 'events.school_id')->get()
            ->map(fn ($row) => ['term' => $taxonomy->resolve(TaxonomyKind::EventCategory, $row->category, $row->school_id), 'count' => (int) $row->aggregate])
            ->groupBy(fn ($r) => $r['term']->key)
            ->map(fn ($rows) => ['term' => $rows->first()['term'], 'count' => $rows->sum('count')])
            ->sortBy(fn ($r) => [$r['term']->school_id !== null, $r['term']->position])
            ->values();
    }

    #[Computed]
    public function events(): Collection
    {
        return $this->baseEvents()
            ->with(['school:id,name,short_name,slug,color,logo_media_id', 'school.logoMedia', 'cover'])
            ->when($this->category !== '', fn ($q) => $q->where('events.category', $this->category))
            ->orderBy('events.starts_at')
            ->limit($this->limit + 1)
            ->get();
    }

    #[Computed]
    public function announcements(): Collection
    {
        $schoolId = $this->schoolId();

        return Announcement::query()->publiclyVisible()
            ->with('school:id,name,short_name,slug,color,logo_media_id')
            ->when($schoolId, fn ($q) => $q->where('announcements.school_id', $schoolId))
            ->orderByRaw('case when pinned_until is not null and pinned_until > ? then 0 else 1 end', [now()])
            ->latest('published_at')
            ->limit($this->soleSchool ? 8 : 4)
            ->get(['id', 'school_id', 'title', 'body', 'priority', 'published_at', 'pinned_until']);
    }

    /** @return array{schools: int, today: int, week: int, announcements: int} */
    #[Computed]
    public function summary(): array
    {
        $public = fn () => Event::query()->publiclyVisible()->reorder()->toBase();

        return [
            'schools' => $this->schools->count(),
            'today' => $public()->where('events.starts_at', '<=', now()->endOfDay())->where(fn ($q) => $q
                ->where('events.starts_at', '>=', now()->startOfDay())->orWhere('events.ends_at', '>=', now()))->count(),
            'week' => $public()->whereBetween('events.starts_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()])->count(),
            'announcements' => Announcement::query()->publiclyVisible()->toBase()->count(),
        ];
    }

    /**
     * The light "educational offer" block: offers of the selected school,
     * shown only when the school (or the whole site) has the feature on.
     */
    #[Computed]
    public function offers(): Collection
    {
        $school = $this->schools->firstWhere('id', $this->schoolId());
        if (! $school || app(Features::class)->disabled(Feature::PublicOffers, $school)) {
            return collect();
        }

        return $school->offers()->where('is_active', true)->orderBy('position')->limit(12)->get(['id', 'school_id', 'kind', 'name']);
    }

    #[Computed]
    public function previewSchool(): ?array
    {
        $school = $this->preview ? School::query()->publiclyListed()->with('logoMedia')->where('slug', $this->preview)->first() : null;
        if (! $school) {
            return null;
        }

        $features = app(Features::class);

        return [
            'school' => $school,
            'offers' => $features->enabled(Feature::PublicOffers, $school) ? $school->offers()->where('is_active', true)->limit(8)->get() : collect(),
            'events' => Event::query()->publiclyVisible()->where('events.school_id', $school->id)->upcoming()->orderBy('events.starts_at')->limit(3)->get(),
            'ics' => $features->enabled(Feature::EventIcs, $school),
        ];
    }

    public function joinWithCode()
    {
        $code = preg_replace('/[^A-Za-z0-9]/', '', $this->code);
        if (strlen($code) < 32) {
            $this->addError('code', __('To nie wygląda na kod zaproszenia. Sprawdź plakat lub e-mail.'));

            return null;
        }

        return $this->redirectRoute('join.show', $code);
    }

    public function mount(): void
    {
        // Portal switched off for the whole site: send people where they can go.
        if (app(Features::class)->disabled(Feature::PublicFront, null)) {
            $this->redirectRoute(auth()->check() ? 'dashboard' : 'login');

            return;
        }
        if (! array_key_exists($this->when, self::timeframes())) {
            $this->when = 'upcoming';
        }
    }

    /** The large tile shows the nearest event of a featured category (e.g. open days), else the nearest one. */
    private function featuredFirst(Collection $events): Collection
    {
        $featured = $events->first(fn (Event $e) => $e->category->is_featured);

        return $featured ? $events->reject(fn (Event $e) => $e->is($featured))->prepend($featured)->values() : $events->values();
    }

    public function render()
    {
        $events = $this->events;
        $activeCategory = $this->categories->firstWhere(fn ($r) => $r['term']->key === $this->category)['term'] ?? null;

        return view('livewire.public.home', [
            'list' => $this->featuredFirst($events->take($this->limit)),
            'hasMore' => $events->count() > $this->limit,
            'filtered' => $this->school !== '' || $this->category !== '' || $this->when !== 'upcoming',
            'currentMonth' => Agenda::month($this->month),
            'schoolLabel' => $this->schools->firstWhere('slug', $this->school)?->short_name,
            'focus' => $this->schools->firstWhere('id', $this->schoolId()),
            'categoryLabel' => $activeCategory?->label(),
            'invites' => app(Features::class)->enabled(Feature::Invites, null),
            'tv' => app(Features::class)->enabled(Feature::TvMode, null),
            'excerpt' => fn (string $html, int $len = 160) => RichText::excerpt(Mentions::forPublic($html), $len),
        ]);
    }
}
