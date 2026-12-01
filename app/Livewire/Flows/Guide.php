<?php

namespace App\Livewire\Flows;

use App\Domain\Flows\SampleTemplates;
use App\Support\CurrentSchool;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** How document flows work, with sample templates one click away. */
#[Title('Jak działają obiegi dokumentów')]
class Guide extends Component
{
    public function install(string $key)
    {
        abort_unless(array_key_exists($key, SampleTemplates::all()), 404);
        $template = SampleTemplates::install($key, Auth::user(), app(CurrentSchool::class)->required());
        Flux::toast(variant: 'success', text: __('Dodano szablon „:name”. Wybierz, kto wykonuje kroki, i uruchom.', ['name' => $template->name]));

        return $this->redirectRoute('flows.create', ['szablon' => $template->id], navigate: true);
    }

    public function render()
    {
        return view('livewire.flows.guide', ['samples' => SampleTemplates::all()]);
    }
}
