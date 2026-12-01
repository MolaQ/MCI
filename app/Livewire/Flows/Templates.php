<?php

namespace App\Livewire\Flows;

use App\Models\FlowTemplate;
use App\Support\CurrentSchool;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Templates of document flows: mine first, then those shared in the school. */
#[Title('Szablony obiegów')]
class Templates extends Component
{
    #[Computed]
    public function templates()
    {
        return FlowTemplate::query()->usableBy(Auth::user(), app(CurrentSchool::class)->required()->id)
            ->with('creator:id,first_name,last_name')->get();
    }

    public function newTemplate()
    {
        $template = FlowTemplate::query()->create([
            'school_id' => app(CurrentSchool::class)->required()->id,
            'created_by' => Auth::id(),
            'name' => __('Nowy szablon'),
            'steps' => [['stage' => 1, 'name' => __('Pierwszy krok'), 'assignee' => '', 'due_days' => null, 'checklist' => null, 'instructions' => null]],
            'is_shared' => false,
        ]);

        return $this->redirectRoute('flows.templates.edit', $template, navigate: true);
    }

    public function render()
    {
        return view('livewire.flows.templates');
    }
}
