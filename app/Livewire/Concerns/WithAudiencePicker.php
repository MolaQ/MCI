<?php

namespace App\Livewire\Concerns;

use App\Domain\Communication\Audience;
use App\Domain\Communication\AudienceGuard;
use App\Enums\Role;
use App\Models\User;
use App\Support\CurrentSchool;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * "Who is it for" picker shared by announcements and events: whole school,
 * roles, groups (optionally with subgroups) and named people, kept as the
 * compact keys of App\Domain\Communication\Audience. The markup is the
 * partial `partials.audience-picker`.
 */
trait WithAudiencePicker
{
    /** @var list<string> */
    public array $audience = [];

    public bool $includeSubgroups = false;

    public string $peopleSearch = '';

    public string $groupFilter = '';

    #[Computed]
    public function groups()
    {
        return app(AudienceGuard::class)->targetableGroups(Auth::user());
    }

    #[Computed]
    public function canTargetSchool(): bool
    {
        return app(AudienceGuard::class)->canTargetWholeSchool(Auth::user());
    }

    /** @return list<Role> */
    public function audienceRoles(): array
    {
        return array_values(array_filter(Role::cases(), fn (Role $r) => $r !== Role::Admin));
    }

    #[Computed]
    public function peopleResults()
    {
        if (mb_strlen(trim($this->peopleSearch)) < 2) {
            return collect();
        }

        return User::query()->activeInSchool(app(CurrentSchool::class)->id())->active()
            ->search($this->peopleSearch)
            ->whereKeyNot(Auth::id())
            ->orderBy('last_name')->limit(6)->get();
    }

    #[Computed]
    public function selectedPeople()
    {
        $ids = collect($this->audience)->filter(fn ($k) => str_starts_with($k, 'user:'))->map(fn ($k) => (int) substr($k, 5));

        return User::query()->whereKey($ids)->orderBy('last_name')->get();
    }

    /** Live "reaches N people" preview. */
    #[Computed]
    public function reach(): int
    {
        try {
            return Audience::fromKeys($this->effectiveAudience())
                ->resolve(app(CurrentSchool::class)->required())
                ->reject(fn ($id) => $id === Auth::id())
                ->count();
        } catch (ValidationException) {
            return 0;
        }
    }

    public function toggle(string $key): void
    {
        $this->audience = in_array($key, $this->audience, true)
            ? array_values(array_diff($this->audience, [$key]))
            : [...$this->audience, $key];

        if ($key === 'everyone' && in_array('everyone', $this->audience, true)) {
            // "Cała szkoła" already covers everyone else.
            $this->audience = ['everyone'];
        }
    }

    public function selectMyGroups(): void
    {
        $mine = Auth::user()->schoolGroups()->pluck('groups.id');
        $keys = $this->groups->whereIn('id', $mine)->map(fn ($g) => 'group:'.$g->id);
        $this->audience = collect($this->audience)->reject(fn ($k) => $k === 'everyone')->merge($keys)->unique()->values()->all();
    }

    public function addPerson(int $id): void
    {
        if (! in_array("user:{$id}", $this->audience, true)) {
            $this->audience[] = "user:{$id}";
        }
        $this->peopleSearch = '';
    }

    public function clearAudience(): void
    {
        $this->audience = [];
    }

    /**
     * The keys as saved: groups become "group+:" when subgroups are wanted
     * and the author may include them.
     *
     * @return list<string>
     */
    protected function effectiveAudience(): array
    {
        if (! $this->includeSubgroups) {
            return $this->audience;
        }

        $guard = app(AudienceGuard::class);

        return array_map(function ($key) use ($guard) {
            if (preg_match('/^group:(\d+)$/', $key, $m) && ($g = $this->groups->firstWhere('id', (int) $m[1])) && $guard->canIncludeSubgroups(Auth::user(), $g)) {
                return 'group+:'.$m[1];
            }

            return $key;
        }, $this->audience);
    }

    /** Fills the picker from saved audience rows. */
    protected function loadAudience(iterable $rows): void
    {
        $this->audience = [];
        foreach ($rows as $row) {
            $type = $row->target_type->value;
            $this->audience[] = $type === 'everyone' ? 'everyone' : $type.':'.$row->target_id;
            $this->includeSubgroups = $this->includeSubgroups || (bool) $row->include_subgroups;
        }
    }
}
