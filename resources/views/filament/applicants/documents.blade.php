{{-- The additional documents a shortlisted applicant was asked for: what is in and what is still to come. --}}
<ul class="divide-y divide-gray-200 rounded-lg border border-gray-200 text-sm dark:divide-white/10 dark:border-white/10">
    @foreach ($applicant->documents as $document)
        <li class="flex flex-wrap items-center gap-3 px-4 py-2.5">
            <x-filament::badge color="success" size="sm">Received</x-filament::badge>
            <span class="min-w-0 flex-1 text-gray-950 [overflow-wrap:anywhere] dark:text-white">{{ $document->name }} <span class="text-gray-500 dark:text-gray-400">{{ $document->created_at->format('j M Y') }}</span></span>
            <x-filament::link :href="route('applicants.supporting-document', [$applicant, $document])" target="_blank">Open</x-filament::link>
        </li>
    @endforeach
    @foreach ($applicant->outstandingDocuments() as $name)
        <li class="flex flex-wrap items-center gap-3 px-4 py-2.5">
            <x-filament::badge color="warning" size="sm">Waiting</x-filament::badge>
            <span class="min-w-0 flex-1 text-gray-950 [overflow-wrap:anywhere] dark:text-white">{{ $name }}</span>
        </li>
    @endforeach
</ul>
