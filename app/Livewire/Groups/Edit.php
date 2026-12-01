<?php

namespace App\Livewire\Groups;

use App\Domain\Media\Actions\ReplaceImage;
use App\Enums\Feature;
use App\Enums\GroupRole;
use App\Enums\MembershipMode;
use App\Enums\TaxonomyKind;
use App\Livewire\Concerns\WithImageUploads;
use App\Models\Group;
use App\Support\Audit;
use App\Support\CurrentSchool;
use App\Support\Features;
use App\Support\Taxonomy;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

class Edit extends Component
{
    use WithImageUploads;

    public $logoUpload = null;

    public ?Group $group = null;

    public string $name = '';

    public string $type = 'custom';

    public string $description = '';

    public string $color = '';

    public string $membership_mode = 'managed';

    public ?int $parent_id = null;

    /** A new private group (`?prywatna=1`): anyone may start one and leads it. */
    #[Url(as: 'prywatna')]
    public bool $private = false;

    public function mount(?Group $group = null): void
    {
        if ($group?->exists) {
            $this->authorize('update', $group);
            $this->group = $group;
            $this->name = $group->name;
            $this->type = $group->type->key;
            $this->description = (string) $group->description;
            $this->color = (string) $group->color;
            $this->membership_mode = $group->membership_mode->value;
            $this->parent_id = $group->parent_id;
            $this->private = (bool) $group->is_private;
        } elseif ($this->private) {
            $this->authorize('createPrivate', Group::class);
            $keys = $this->typeOptions()->pluck('key');
            $this->type = $keys->contains('custom') ? 'custom' : (string) $keys->last();
        } else {
            $this->authorize('create', Group::class);
            $keys = $this->typeOptions()->pluck('key');
            $this->type = $keys->contains($this->type) ? $this->type : (string) $keys->last();
        }
    }

    /** Types offered in this school; an archived one stays while it is the group's own. */
    private function typeOptions()
    {
        $original = $this->group?->getRawOriginal('type');

        return app(Taxonomy::class)->options(TaxonomyKind::GroupType, app(CurrentSchool::class)->get(), $original);
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in($this->typeOptions()->pluck('key')->all())],
            'description' => ['nullable', 'string', 'max:2000'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'membership_mode' => ['required', Rule::enum(MembershipMode::class)],
            'logoUpload' => $this->imageUploadRule(),
            'parent_id' => ['nullable', 'integer', Rule::exists('groups', 'id')->whereNull('deleted_at')->where('school_id', app(CurrentSchool::class)->id()), Rule::notIn([$this->group?->id]), $this->noCycle(...)],
        ];
    }

    /**
     * The new parent may not be this group or any of its descendants.
     */
    private function noCycle(string $attribute, mixed $value, \Closure $fail): void
    {
        if (! $this->group || ! $value) {
            return;
        }

        $seen = [];
        for ($id = (int) $value; $id && ! isset($seen[$id]); $id = (int) Group::query()->whereKey($id)->value('parent_id')) {
            if ($id === $this->group->id) {
                $fail(__('Grupa nadrzędna nie może być grupą podrzędną tej grupy.'));

                return;
            }
            $seen[$id] = true;
        }
    }

    protected function validationAttributes(): array
    {
        return ['name' => __('nazwa'), 'color' => __('kolor')];
    }

    public function save()
    {
        $this->authorize($this->group ? 'update' : ($this->private ? 'createPrivate' : 'create'), $this->group ?? Group::class);
        $data = $this->validate();
        if ($this->private) {
            // A private group stands alone and only its leaders add people.
            $data['parent_id'] = null;
            $data['membership_mode'] = MembershipMode::Managed->value;
        }
        unset($data['logoUpload']);
        $data['color'] = $data['color'] ?: null;
        $data['description'] = $data['description'] ?: null;

        if ($this->group) {
            // Leaders may edit the description/colour of their group, but not
            // its type, hierarchy or how people join it.
            if (! Auth::user()->can('create', Group::class) || $this->group->is_private) {
                $data = array_intersect_key($data, array_flip(['name', 'description', 'color']));
            }
            $this->group->update($data);
            if (! $this->group->is_private) {
                Audit::log('group.updated', $this->group, ['changed' => array_keys($this->group->getChanges())]);
            }
            $group = $this->group;
        } else {
            $group = DB::transaction(function () use ($data) {
                $group = Group::query()->create($data + ['created_by' => Auth::id(), 'is_private' => $this->private]);
                if ($this->private) {
                    $group->members()->attach(Auth::id(), ['role' => GroupRole::Leader->value]);
                }

                return $group;
            });
            // A private group leaves no trace in the school journal.
            if (! $group->is_private) {
                Audit::log('group.created', $group, ['name' => $group->name]);
            }
        }

        if ($this->logoUpload && app(Features::class)->enabled(Feature::GroupLogos)) {
            app(ReplaceImage::class)->handle($group, 'logo_media_id', $this->logoUpload, 'logo', false, Auth::user(), 'logoUpload');
        }

        Flux::toast(variant: 'success', text: __('Zapisano grupę.'));

        return $this->redirectRoute('groups.show', $group, navigate: true);
    }

    public function updatedLogoUpload(): void
    {
        $this->validateOnly('logoUpload');
    }

    public function removeLogo(ReplaceImage $replace): void
    {
        $this->authorize('update', $this->group);
        $replace->handle($this->group, 'logo_media_id', null, 'logo', false, Auth::user(), 'logoUpload', remove: true);
        Flux::toast(text: __('Usunięto logo grupy.'));
    }

    public function delete()
    {
        $this->authorize('delete', $this->group);

        if (! $this->group->is_private) {
            Audit::log('group.deleted', $this->group, ['name' => $this->group->name]);
        }
        $this->group->members()->detach();
        $this->group->delete();

        Flux::toast(text: __('Usunięto grupę.'));

        return $this->redirectRoute('groups.index', navigate: true);
    }

    public function render()
    {
        $canChangeStructure = Auth::user()->can('create', Group::class) && ! $this->private;

        return view('livewire.groups.edit', [
            'types' => $this->typeOptions(),
            'modes' => MembershipMode::cases(),
            // Leaders cannot change the hierarchy, so they get no list of other groups.
            'parents' => $canChangeStructure
                ? Group::query()->inCurrentSchool()->when($this->group, fn ($q) => $q->whereKeyNot($this->group->id))->orderBy('name')->get(['id', 'name'])
                : Group::query()->whereKey($this->group?->parent_id)->get(['id', 'name']),
            'canChangeStructure' => $canChangeStructure,
            'private' => $this->private,
        ])->title($this->group ? $this->group->name : ($this->private ? __('Nowa grupa prywatna') : __('Nowa grupa')));
    }
}
