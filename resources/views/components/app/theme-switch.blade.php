{{-- Light / dark / system, three small icon buttons. Saved for signed-in people (window.mciTheme). --}}
<div {{ $attributes->class('inline-flex items-center gap-0.5 rounded-full border border-zinc-200 bg-white p-0.5 dark:border-zinc-700 dark:bg-zinc-800') }} role="group" aria-label="{{ __('Motyw') }}" x-data data-theme-switch>
    @foreach (['light' => ['sun', __('Jasny')], 'dark' => ['moon', __('Ciemny')], 'system' => ['computer-desktop', __('Systemowy')]] as $value => [$icon, $label])
        <button type="button" x-on:click="mciTheme(@js($value))" title="{{ $label }}" aria-label="{{ __('Motyw: :name', ['name' => $label]) }}"
            :aria-pressed="$flux.appearance === @js($value)"
            :class="$flux.appearance === @js($value) ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white'"
            class="flex size-7 items-center justify-center rounded-full transition-colors">
            <flux:icon :name="$icon" variant="micro" />
        </button>
    @endforeach
</div>
