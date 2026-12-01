<?php

namespace App\Livewire\Flows;

use App\Domain\Flows\FlowEngine;
use App\Models\Event;
use App\Models\Flow;
use App\Models\FlowTemplate;
use App\Support\CurrentSchool;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Nowy obieg (or editing one's own template at /szablony/{id}): pick a
 * template or start empty, then list the steps. Steps with the same stage
 * number run at the same time; a higher number waits for the lower one.
 */
class Create extends Component
{
    #[Url(as: 'szablon', except: '')]
    public string $templateId = '';

    #[Url(as: 'wydarzenie', except: '')]
    public string $eventId = '';

    /** Editing this template instead of starting a flow. */
    public ?FlowTemplate $editing = null;

    public string $title = '';

    public string $description = '';

    public bool $saveAsTemplate = false;

    public string $templateName = '';

    public bool $templateShared = true;

    /** @var list<array{stage: int|string, name: string, assignee: string, due_days: int|string|null, checklist: string, instructions: string}> */
    public array $steps = [];

    public function mount(?FlowTemplate $template = null): void
    {
        $school = app(CurrentSchool::class)->required();
        Gate::authorize('create', Flow::class);

        if ($template?->exists) {
            abort_unless($template->school_id === $school->id && $template->created_by === Auth::id(), 403);
            $this->editing = $template;
            $this->templateName = $template->name;
            $this->description = (string) $template->description;
            $this->templateShared = $template->is_shared;
            $this->steps = $this->rowsFrom($template->steps);

            return;
        }

        if ($this->eventId !== '') {
            $event = Event::query()->whereKey((int) $this->eventId)->where('school_id', $school->id)->first();
            if ($event && Gate::allows('view', $event)) {
                $this->title = __('Przygotowania: :event', ['event' => $event->title]);
            } else {
                $this->eventId = '';
            }
        }
        if ($this->templateId !== '') {
            $this->useTemplate((int) $this->templateId);
        }
        if ($this->steps === []) {
            $this->steps = [$this->blankStep(1)];
        }
    }

    #[Computed]
    public function templates()
    {
        return FlowTemplate::query()->usableBy(Auth::user(), app(CurrentSchool::class)->id())->with('creator:id,first_name,last_name')->get();
    }

    #[Computed]
    public function event(): ?Event
    {
        // eventId is client-writable: scope and authorize on every request.
        $event = $this->eventId !== '' ? Event::query()->whereKey((int) $this->eventId)->where('school_id', app(CurrentSchool::class)->id())->first() : null;

        return $event && Gate::allows('view', $event) ? $event : null;
    }

    /** @return array<string, array<string, string>> label => [key => name] */
    #[Computed]
    public function assigneeOptions(): array
    {
        return app(FlowEngine::class)->assigneeOptions(app(CurrentSchool::class)->required());
    }

    public function useTemplate(int $id): void
    {
        $template = $this->templates->firstWhere('id', $id);
        if (! $template) {
            return;
        }
        $this->templateId = (string) $template->id;
        if ($this->eventId === '' && ($this->title === '' || $this->templates->contains('name', $this->title))) {
            $this->title = $template->name;
        }
        $this->description = (string) $template->description;
        $this->steps = $this->rowsFrom($template->steps);
    }

    public function clearTemplate(): void
    {
        $this->templateId = '';
        $this->steps = [$this->blankStep(1)];
    }

    /** Adds a step: in the same stage as the last one (parallel) or in a new stage after it. */
    public function addStep(bool $parallel = false): void
    {
        $last = (int) (collect($this->steps)->max('stage') ?: 0);
        $this->steps[] = $this->blankStep($parallel ? max(1, $last) : $last + 1);
    }

    public function removeStep(int $i): void
    {
        unset($this->steps[$i]);
        $this->steps = array_values($this->steps);
        if ($this->steps === []) {
            $this->steps = [$this->blankStep(1)];
        }
    }

    public function save(FlowEngine $engine)
    {
        $school = app(CurrentSchool::class)->required();
        $user = Auth::user();
        $steps = $this->sortedSteps();

        if ($this->editing) {
            $this->validate(['templateName' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:2000']], [], ['templateName' => __('nazwa szablonu')]);
            $this->editing->update([
                'name' => $this->templateName,
                'description' => $this->description ?: null,
                'is_shared' => $this->templateShared,
                'steps' => $engine->normalizeSteps($school, $user, $steps, template: true),
            ]);
            Flux::toast(variant: 'success', text: __('Zapisano szablon.'));

            return $this->redirectRoute('flows.templates', navigate: true);
        }

        $this->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'templateName' => [$this->saveAsTemplate ? 'required' : 'nullable', 'string', 'max:150'],
        ], [], ['title' => __('tytuł'), 'templateName' => __('nazwa szablonu')]);

        $flow = $engine->create($user, $school, [
            'title' => $this->title,
            'description' => $this->description,
            'event_id' => $this->eventId !== '' ? (int) $this->eventId : null,
            'template_id' => $this->templateId !== '' ? (int) $this->templateId : null,
        ], $steps);

        if ($this->saveAsTemplate) {
            FlowTemplate::query()->create([
                'school_id' => $school->id,
                'created_by' => $user->id,
                'name' => $this->templateName,
                'description' => $this->description ?: null,
                'is_shared' => $this->templateShared,
                'steps' => $flow->steps()->get()->map(fn ($s) => $s->only(['stage', 'name', 'instructions', 'assignee', 'due_days', 'checklist']))->all(),
            ]);
        }

        Flux::toast(variant: 'success', text: __('Obieg ruszył. Osoby z pierwszego etapu dostały zadania.'));

        return $this->redirectRoute('flows.show', $flow, navigate: true);
    }

    public function deleteTemplate()
    {
        abort_unless($this->editing && $this->editing->created_by === Auth::id(), 403);
        $this->editing->delete();
        Flux::toast(text: __('Usunięto szablon.'));

        return $this->redirectRoute('flows.templates', navigate: true);
    }

    /** Steps ordered by stage, keeping the order within a stage. */
    private function sortedSteps(): array
    {
        return collect($this->steps)->values()->map(fn ($s, $i) => $s + ['_i' => $i])
            ->sortBy([['stage', 'asc'], ['_i', 'asc']])
            ->map(fn ($s) => [
                'stage' => (int) $s['stage'] ?: 1,
                'name' => $s['name'],
                'assignee' => $s['assignee'],
                'due_days' => $s['due_days'],
                'checklist' => $s['checklist'],
                'instructions' => $s['instructions'],
            ])->values()->all();
    }

    private function rowsFrom(?array $steps): array
    {
        return collect($steps ?? [])->map(fn ($s) => [
            'stage' => (int) ($s['stage'] ?? 1),
            'name' => (string) ($s['name'] ?? ''),
            'assignee' => (string) ($s['assignee'] ?? ''),
            'due_days' => $s['due_days'] ?? '',
            'checklist' => implode("\n", (array) ($s['checklist'] ?? [])),
            'instructions' => (string) ($s['instructions'] ?? ''),
        ])->values()->all() ?: [$this->blankStep(1)];
    }

    private function blankStep(int $stage): array
    {
        return ['stage' => $stage, 'name' => '', 'assignee' => '', 'due_days' => '', 'checklist' => '', 'instructions' => ''];
    }

    public function render()
    {
        $title = $this->editing ? __('Szablon: :name', ['name' => $this->editing->name]) : __('Nowy obieg dokumentów');

        return view('livewire.flows.create', [
            'stages' => collect($this->steps)->map(fn ($s, $i) => $s + ['i' => $i])->groupBy(fn ($s) => (int) $s['stage'] ?: 1)->sortKeys(),
        ])->title($title);
    }
}
