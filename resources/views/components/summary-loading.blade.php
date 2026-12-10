@props(['title' => 'Preparing this summary'])

<div {{ $attributes->class(['bg-gray-900 border border-gray-800 rounded-lg p-5 mb-4']) }} role="status" aria-live="polite">
    <div class="flex items-center gap-3">
        <svg class="size-5 shrink-0 text-amber-400 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" />
            <path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
        </svg>
        <div>
            <p class="text-sm font-medium text-gray-100">{{ $title }}</p>
            <p class="mt-1 text-xs text-gray-400">This can take a few minutes. Results will appear automatically when ready.</p>
        </div>
    </div>
    <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-gray-800" role="progressbar" aria-label="Summary preparation in progress">
        <div class="h-full w-1/3 rounded-full bg-amber-400 motion-safe:animate-summary-progress"></div>
    </div>
    <p class="mt-3 text-xs text-gray-500">You can keep browsing while this finishes.</p>
</div>
