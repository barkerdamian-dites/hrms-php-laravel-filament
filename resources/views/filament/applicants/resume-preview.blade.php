<div>
    @if (! $exists)
        <p class="text-sm text-danger-600">The resume file could not be found in storage.</p>
    @elseif ($isPdf)
        <iframe src="{{ $url }}" class="w-full rounded-lg border border-gray-200 dark:border-white/10" style="height: 75vh;" title="Resume preview"></iframe>
    @else
        <p class="text-sm text-gray-600 dark:text-gray-300">
            Word documents can't be previewed in the browser.
            <a href="{{ $url }}" class="font-medium text-primary-600 underline" target="_blank" rel="noopener">Open the file</a>
            or use <strong>Download Resume</strong>.
        </p>
    @endif
</div>
