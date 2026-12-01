<?php

namespace App\Livewire\Events;

use App\Domain\Communication\Audience;
use App\Domain\Media\Actions\ReplaceImage;
use App\Enums\ContentVisibility;
use App\Enums\Feature;
use App\Enums\TaxonomyKind;
use App\Livewire\Concerns\WithAudiencePicker;
use App\Livewire\Concerns\WithImageUploads;
use App\Models\Event;
use App\Models\Group;
use App\Models\School;
use App\Models\User;
use App\Support\Audit;
use App\Support\CurrentSchool;
use App\Support\Features;
use App\Support\Taxonomy;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Edit extends Component
{
    use WithAudiencePicker, WithImageUploads;

    /** @var list<int> */
    public array $organizerIds = [];

    public string $organizerSearch = '';

    public $coverUpload = null;

    #[Locked]
    public ?string $coverUrl = null;

    #[Locked]
    public ?int $eventId = null;

    public string $title = '';

    public string $category = 'other';

    public string $date = '';

    public string $start_time = '';

    public string $end_date = '';

    public string $end_time = '';

    public bool $all_day = false;

    public string $location = '';

    public string $visibility = 'school_only';

    public string $description = '';

    public string $public_description = '';

    public bool $cancelled = false;

    public function mount(?Event $event = null): void
    {
        if ($event?->exists) {
            $this->authorize('update', $event);
            $this->eventId = $event->id;
            $this->title = $event->title;
            $this->location = (string) $event->location;
            $this->all_day = (bool) $event->all_day;
            $this->category = $event->category->key;
            $this->visibility = $event->visibility->value;
            $this->description = (string) $event->description;
            $this->public_description = (string) $event->public_description;
            $this->date = $event->starts_at->format('Y-m-d');
            $this->start_time = $event->all_day ? '' : $event->starts_at->format('H:i');
            $this->end_date = $event->ends_at?->format('Y-m-d') ?? '';
            $this->end_time = $event->ends_at && ! $event->all_day ? $event->ends_at->format('H:i') : '';
            $this->cancelled = $event->status === 'cancelled';
            $this->coverUrl = $event->cover?->url();
            $this->loadAudience($event->audience);
            // Events from before audiences existed were for the whole school.
            $this->audience = $this->audience ?: ['everyone'];
            $this->organizerIds = $event->organizers()->pluck('users.id')->all();
        } else {
            $this->authorize('create', Event::class);
            $keys = $this->categoryOptions()->pluck('key');
            $this->category = $keys->contains($this->category) ? $this->category : (string) $keys->last();
            $this->date = now()->addWeek()->format('Y-m-d');
            $this->start_time = '10:00';
            $this->organizerIds = [Auth::id()];
        }
    }

    #[Computed]
    public function organizerResults()
    {
        if (mb_strlen(trim($this->organizerSearch)) < 2) {
            return collect();
        }

        return User::query()->activeInSchool(app(CurrentSchool::class)->id())->active()
            ->search($this->organizerSearch)->whereKeyNot($this->organizerIds)
            ->orderBy('last_name')->limit(6)->get();
    }

    #[Computed]
    public function organizers()
    {
        return User::query()->whereKey($this->organizerIds)->orderBy('last_name')->get();
    }

    /**
     * An event's audience only decides whose "Moje" calendar shows it (no
     * message is sent), so anyone who may create the event may address the
     * whole school, a role or any group of it; groups and people must
     * belong to the school.
     */
    #[Computed]
    public function groups()
    {
        return Group::query()->where('school_id', app(CurrentSchool::class)->id())->orderBy('name')->get();
    }

    #[Computed]
    public function canTargetSchool(): bool
    {
        return true;
    }

    private function assertAudienceInSchool(Audience $audience, School $school): void
    {
        $groupIds = collect($audience->rows())->where('target_type', 'group')->pluck('target_id')->map(fn ($id) => (int) $id);
        $userIds = collect($audience->rows())->where('target_type', 'user')->pluck('target_id')->map(fn ($id) => (int) $id);
        $ok = Group::query()->where('school_id', $school->id)->whereKey($groupIds)->count() === $groupIds->unique()->count()
            && User::query()->inSchool($school)->whereKey($userIds)->count() === $userIds->unique()->count();
        if (! $ok) {
            throw ValidationException::withMessages(['audience' => __('Odbiorcy muszą należeć do tej szkoły.')]);
        }
    }

    public function addOrganizer(int $id): void
    {
        $this->organizerIds = array_values(array_unique([...$this->organizerIds, $id]));
        $this->organizerSearch = '';
    }

    public function removeOrganizer(int $id): void
    {
        $this->organizerIds = array_values(array_diff($this->organizerIds, [$id]));
    }

    /** Categories offered in this school; an archived one stays while it is the event's own. */
    private function categoryOptions()
    {
        $original = $this->eventId ? Event::query()->whereKey($this->eventId)->toBase()->value('category') : null;

        return app(Taxonomy::class)->options(TaxonomyKind::EventCategory, app(CurrentSchool::class)->get(), $original);
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in($this->categoryOptions()->pluck('key')->all())],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => [$this->all_day ? 'nullable' : 'required', 'nullable', 'date_format:H:i'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:150'],
            'visibility' => ['required', Rule::in(array_map(fn ($v) => $v->value, ContentVisibility::selectable()))],
            'description' => ['nullable', 'string', 'max:5000'],
            'public_description' => ['nullable', 'string', 'max:3000'],
            'coverUpload' => $this->imageUploadRule(),
            'audience' => ['array', 'max:200'],
            'audience.*' => ['string', 'max:40'],
            'organizerIds' => ['array', 'max:50'],
            'organizerIds.*' => ['integer'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['title' => __('nazwa'), 'date' => __('data'), 'start_time' => __('godzina rozpoczęcia'), 'end_date' => __('data zakończenia')];
    }

    public function save()
    {
        $event = $this->eventId ? Event::query()->findOrFail($this->eventId) : null;
        $this->authorize($event ? 'update' : 'create', $event ?? Event::class);
        $this->validate();

        if ($this->visibility === ContentVisibility::Public->value && app(Features::class)->disabled(Feature::PublicEvents)) {
            $this->addError('visibility', __('Wydarzenia publiczne są wyłączone w tej szkole.'));

            return null;
        }
        if ($this->coverUpload && app(Features::class)->disabled(Feature::EventCovers)) {
            $this->addError('coverUpload', __('Obrazy wydarzeń są wyłączone.'));

            return null;
        }

        if ($this->visibility === ContentVisibility::Public->value && ! Auth::user()->can('publishPublic', Event::class)) {
            $this->addError('visibility', __('Nie możesz publikować wydarzeń publicznie. Wybierz inny poziom widoczności.'));

            return null;
        }

        if ($this->audience === []) {
            $this->addError('audience', __('Wybierz, dla kogo jest wydarzenie (np. cała szkoła, grupa albo konkretne osoby).'));

            return null;
        }
        $school = app(CurrentSchool::class)->required();
        $audience = Audience::fromKeys($this->effectiveAudience());
        $this->assertAudienceInSchool($audience, $school);
        $organizerIds = User::query()->inSchool($school)->whereKey($this->organizerIds)->pluck('users.id')->all();

        $startsAt = CarbonImmutable::parse($this->date.' '.($this->all_day ? '00:00' : $this->start_time));
        $endsAt = null;
        if ($this->end_date !== '' || $this->end_time !== '') {
            $endsAt = CarbonImmutable::parse(($this->end_date ?: $this->date).' '.($this->all_day ? '23:59' : ($this->end_time ?: $this->start_time)));
            if ($endsAt->lt($startsAt)) {
                $this->addError('end_time', __('Koniec musi być po rozpoczęciu.'));

                return null;
            }
        }

        $data = [
            'title' => trim($this->title),
            'category' => $this->category,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'all_day' => $this->all_day,
            'location' => trim($this->location) ?: null,
            'visibility' => $this->visibility,
            'description' => trim($this->description) ?: null,
            'public_description' => trim($this->public_description) ?: null,
            'status' => $this->cancelled ? 'cancelled' : 'planned',
        ];

        $event = DB::transaction(function () use ($event, $data, $audience, $organizerIds) {
            if ($event) {
                $event->update($data);
                Audit::log('event.updated', $event, ['changed' => array_keys($event->getChanges())]);
            } else {
                $event = Event::query()->create($data + ['school_id' => app(CurrentSchool::class)->id(), 'owner_id' => Auth::id()]);
                Audit::log('event.created', $event, ['title' => $event->title, 'visibility' => $event->visibility->value]);
            }
            $event->audience()->delete();
            $event->audience()->createMany($audience->rows());
            $event->organizers()->sync($organizerIds);

            return $event;
        });

        // The cover may leave the building only together with a public event.
        $public = $event->visibility === ContentVisibility::Public;
        app(ReplaceImage::class)->handle($event, 'cover_media_id', $this->coverUpload, 'cover', $public, Auth::user(), 'coverUpload');
        ReplaceImage::syncVisibility($event->cover_media_id, $public);

        Flux::toast(variant: 'success', text: __('Zapisano wydarzenie.'));

        return $this->redirectRoute('events.show', $event, navigate: true);
    }

    public function updatedCoverUpload(): void
    {
        $this->validateOnly('coverUpload');
    }

    public function removeCover(ReplaceImage $replace): void
    {
        $event = Event::query()->findOrFail($this->eventId);
        $this->authorize('update', $event);
        $replace->handle($event, 'cover_media_id', null, 'cover', false, Auth::user(), 'coverUpload', remove: true);
        $this->coverUrl = null;
    }

    public function delete()
    {
        $event = Event::query()->findOrFail($this->eventId);
        $this->authorize('delete', $event);

        Audit::log('event.deleted', $event, ['title' => $event->title]);
        $event->delete();
        Flux::toast(text: __('Usunięto wydarzenie.'));

        return $this->redirectRoute('events.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.events.edit', [
            'categories' => $this->categoryOptions(),
            'visibilities' => array_values(array_filter(ContentVisibility::selectable(),
                fn ($v) => $v !== ContentVisibility::Public || app(Features::class)->enabled(Feature::PublicEvents) || $this->visibility === 'public')),
            'canPublishPublic' => Auth::user()->can('publishPublic', Event::class),
        ])->title($this->eventId ? $this->title : __('Nowe wydarzenie'));
    }
}
