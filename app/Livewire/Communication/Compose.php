<?php

namespace App\Livewire\Communication;

use App\Domain\Communication\Actions\PublishAnnouncement;
use App\Domain\Communication\AudienceGuard;
use App\Enums\AnnouncementPriority;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role;
use App\Livewire\Concerns\WithAudiencePicker;
use App\Livewire\Concerns\WithImageUploads;
use App\Models\Announcement;
use App\Models\Event;
use App\Support\CurrentSchool;
use App\Support\Features;
use App\Support\Mentions;
use App\Support\RichText;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

#[Title('Nowy komunikat')]
class Compose extends Component
{
    use WithAudiencePicker, WithImageUploads;

    /** The editor uploads one finished image here; it is moved into $images. */
    public $newImage = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $images = [];

    public string $title = '';

    public string $body = '';

    public string $priority = 'normal';

    public bool $requires_confirmation = false;

    public bool $pinned = false;

    public bool $is_public = false;

    public string $when = 'now';

    public string $publish_at = '';

    public string $expiry = '';

    #[Url(as: 'grupa', except: '')]
    public string $preselectGroup = '';

    /** The event this message is about (optional); `?wydarzenie=ID` preselects it. */
    #[Url(as: 'wydarzenie', except: '')]
    public string $eventId = '';

    public function mount(AudienceGuard $guard): void
    {
        $this->authorize('create', Announcement::class);

        if ($this->preselectGroup !== '' && $this->groups->contains('id', (int) $this->preselectGroup)) {
            $this->audience[] = 'group:'.(int) $this->preselectGroup;
        }
    }

    /** Upcoming (and today's) events of the school this person can see, to link the message to. */
    #[Computed]
    public function eventOptions()
    {
        return Event::query()->visibleTo(Auth::user())
            ->where('events.school_id', app(CurrentSchool::class)->id())
            ->where('events.status', '!=', 'cancelled')->upcoming()
            ->orderBy('starts_at')->limit(40)->get(['id', 'title', 'starts_at']);
    }

    #[Computed]
    public function canPublishPublic(): bool
    {
        return Auth::user()->can(Permission::EventsPublishPublic->value)
            && app(Features::class)->enabled(Feature::PublicAnnouncements);
    }

    #[Computed]
    public function mentionsInBody(): int
    {
        return substr_count($this->body, 'data-type="mention"');
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:100000'],
            'priority' => ['required', Rule::enum(AnnouncementPriority::class)],
            'audience' => ['array'],
            'audience.*' => ['string', 'max:40'],
            'when' => ['required', Rule::in(['now', 'later'])],
            'eventId' => ['nullable', 'regex:/^\d*$/'],
            'publish_at' => ['nullable', 'required_if:when,later', 'date', 'after:now'],
            'expiry' => ['nullable', Rule::in(['', '1', '7', '30'])],
            'images' => ['array', 'max:'.config('mci.media.max_post_images')],
            'images.*' => $this->imageUploadRule(),
        ];
    }

    protected function validationAttributes(): array
    {
        return ['title' => __('tytuł'), 'body' => __('treść'), 'publish_at' => __('termin publikacji')];
    }

    public function updatedNewImage(): void
    {
        $this->validateOnly('newImage', ['newImage' => $this->imageUploadRule()]);

        if (app(Features::class)->disabled(Feature::AnnouncementImages)) {
            $this->addError('newImage', __('Obrazy w komunikatach są wyłączone.'));
        } elseif (count($this->images) >= config('mci.media.max_post_images')) {
            $this->addError('newImage', __('Możesz dodać najwyżej :count obrazów.', ['count' => config('mci.media.max_post_images')]));
        } elseif ($this->newImage) {
            $this->images[] = $this->newImage;
        }
        $this->newImage = null;
    }

    public function removeImage(int $index): void
    {
        unset($this->images[$index]);
        $this->images = array_values($this->images);
    }

    public function moveImage(int $index, int $direction): void
    {
        $target = $index + $direction;
        if (isset($this->images[$index], $this->images[$target])) {
            [$this->images[$index], $this->images[$target]] = [$this->images[$target], $this->images[$index]];
        }
    }

    public function save(PublishAnnouncement $publish)
    {
        $this->authorize('create', Announcement::class);
        $this->validate();

        $publishAt = $this->when === 'later' && $this->publish_at ? Carbon::parse($this->publish_at) : now();

        try {
            $announcement = $publish->handle(Auth::user(), app(CurrentSchool::class)->required(), [
                'title' => $this->title,
                'body' => $this->body,
                'priority' => $this->priority,
                'requires_confirmation' => $this->requires_confirmation,
                'is_public' => $this->is_public && $this->canPublishPublic,
                'publish_at' => $this->when === 'later' ? $publishAt : null,
                'expires_at' => $this->expiry !== '' ? $publishAt->copy()->addDays((int) $this->expiry) : null,
                'pinned' => $this->pinned,
                'event_id' => $this->eventId !== '' ? (int) $this->eventId : null,
            ], $this->effectiveAudience(), $this->images);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return null;
        }

        Flux::toast(variant: 'success', text: $announcement->published_at->isFuture()
            ? __('Zaplanowano komunikat na :date.', ['date' => $announcement->published_at->translatedFormat('j F, H:i')])
            : trans_choice('Wysłano do :count osoby.|Wysłano do :count osób.|Wysłano do :count osób.', $announcement->recipients_count));

        return $this->redirectRoute('communication.show', $announcement, navigate: true);
    }

    public function render()
    {
        return view('livewire.communication.compose', [
            'priorities' => AnnouncementPriority::cases(),
            'roles' => array_filter(Role::cases(), fn (Role $r) => $r !== Role::Admin),
            'publicPreview' => $this->is_public ? Mentions::forPublic(RichText::sanitize($this->body)) : null,
        ]);
    }
}
