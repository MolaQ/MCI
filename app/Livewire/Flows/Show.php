<?php

namespace App\Livewire\Flows;

use App\Domain\Flows\Actions\AddFlowFile;
use App\Domain\Flows\FlowEngine;
use App\Domain\Tasks\Actions\ChangeTaskStatus;
use App\Enums\TaskStatus;
use App\Models\Flow;
use App\Models\FlowFile;
use App\Models\FlowStep;
use App\Models\Task;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One flow: stages as a timeline (done ones can be previewed with who
 * finished them and which files they added), the current step's actions,
 * documents with every version, and the owner's controls.
 */
class Show extends Component
{
    use WithFileUploads;

    public Flow $flow;

    public $upload = null;

    public string $document = '';

    public string $note = '';

    public ?int $uploadStep = null;

    /** @var array{stage: int|string, name: string, assignee: string, due_days: int|string|null, checklist: string, instructions: string} */
    public array $newStep = ['stage' => '', 'name' => '', 'assignee' => '', 'due_days' => '', 'checklist' => '', 'instructions' => ''];

    public function mount(Flow $flow): void
    {
        $this->authorize('view', $flow);
        $this->flow = $flow;
        $this->newStep['stage'] = $flow->current_stage;
        $this->uploadStep = $this->myActiveSteps->first()?->id;
    }

    #[Computed]
    public function keys(): array
    {
        return FlowStep::keysFor(Auth::user(), $this->flow->school_id);
    }

    #[Computed]
    public function steps()
    {
        return $this->flow->steps()->with(['task.checklist', 'completer:id,first_name,last_name'])->withCount('files')->get();
    }

    #[Computed]
    public function myActiveSteps()
    {
        return $this->steps->where('status', 'active')->whereIn('assignee', $this->keys);
    }

    #[Computed]
    public function documents()
    {
        return $this->flow->files()->with(['uploader:id,first_name,last_name', 'step:id,name,stage'])->get()->groupBy('document');
    }

    /** @return array<string, array<string, string>> */
    #[Computed]
    public function assigneeOptions(): array
    {
        return app(FlowEngine::class)->assigneeOptions($this->flow->school);
    }

    public function completeStep(int $stepId, ChangeTaskStatus $change): void
    {
        $step = $this->steps->firstWhere('id', $stepId);
        abort_unless($step && $step->task_id, 404);
        $change->handle(Auth::user(), Task::query()->findOrFail($step->task_id), TaskStatus::Done);
        $this->refreshFlow();
        Flux::toast(variant: 'success', text: $this->flow->status === 'completed' ? __('Obieg zakończony.') : __('Krok zrobiony. Obieg idzie dalej.'));
    }

    public function skipStep(int $stepId, FlowEngine $engine): void
    {
        $this->authorize('manage', $this->flow);
        $step = $this->steps->firstWhere('id', $stepId);
        abort_unless($step, 404);
        $engine->skip(Auth::user(), $step);
        $this->refreshFlow();
        Flux::toast(text: __('Pominięto krok „:name”.', ['name' => $step->name]));
    }

    public function addStep(FlowEngine $engine): void
    {
        $this->authorize('manage', $this->flow);
        $engine->addStep(Auth::user(), $this->flow, $this->newStep + ['stage' => $this->flow->current_stage]);
        $this->newStep = ['stage' => $this->flow->current_stage, 'name' => '', 'assignee' => '', 'due_days' => '', 'checklist' => '', 'instructions' => ''];
        $this->refreshFlow();
        Flux::modal('add-step')->close();
        Flux::toast(variant: 'success', text: __('Dodano krok.'));
    }

    public function cancelFlow(FlowEngine $engine): void
    {
        $this->authorize('manage', $this->flow);
        $engine->cancel(Auth::user(), $this->flow);
        $this->refreshFlow();
        Flux::toast(text: __('Obieg zatrzymany. Otwarte zadania anulowano.'));
    }

    public function addFile(AddFlowFile $add): void
    {
        $this->authorize('upload', $this->flow);
        $this->validate([
            'upload' => ['required', 'file', 'max:'.FlowFile::MAX_KB, 'mimes:'.implode(',', FlowFile::EXTENSIONS)],
            'document' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['upload' => __('plik'), 'document' => __('dokument')]);

        $step = $this->uploadStep ? $this->steps->firstWhere('id', $this->uploadStep) : null;
        $file = $add->handle(Auth::user(), $this->flow, $this->upload, $this->document, $step, $this->note);

        $this->reset('upload', 'document', 'note');
        $this->refreshFlow();
        Flux::toast(variant: 'success', text: __('Dodano: :doc (wersja :v).', ['doc' => $file->document, 'v' => $file->version]));
    }

    /** Fills the upload form to add the next version of a document. */
    public function newVersion(string $document): void
    {
        $this->document = $document;
    }

    private function refreshFlow(): void
    {
        $this->flow->refresh();
        unset($this->steps, $this->myActiveSteps, $this->documents);
    }

    public function render()
    {
        // Every request, not only mount(): losing a group or role ends access on an open page too.
        $this->authorize('view', $this->flow);

        return view('livewire.flows.show', [
            'stages' => $this->steps->groupBy('stage')->sortKeys(),
            'isOwner' => $this->flow->owner_id === Auth::id(),
            'progress' => $this->flow->progress(),
        ])->title($this->flow->title);
    }
}
