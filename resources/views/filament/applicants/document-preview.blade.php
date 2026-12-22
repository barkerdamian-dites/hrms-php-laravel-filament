<div>
    @if (! $exists)
        <p class="text-sm text-danger-600">The file could not be found in storage.</p>
    @elseif ($viewUrl)
        <iframe src="{{ $viewUrl }}" class="w-full rounded-lg border border-gray-200 dark:border-white/10" style="height: 75vh;" title="{{ $title }}"></iframe>
    @else
        <p class="text-sm text-gray-600 dark:text-gray-300">
            This is an older Word file (.doc), which can't be shown in the browser.
            <a href="{{ $fileUrl }}" class="font-medium text-primary-600 underline">Download it</a> to read it.
        </p>
    @endif
</div>
