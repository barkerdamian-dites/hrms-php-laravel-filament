{{-- Everything an approver needs to decide on an application. --}}
@php
    $files = collect(['resume' => 'Resume', 'cover-letter' => 'Cover letter'])
        ->filter(fn (string $label, string $document): bool => $applicant->hasDocument($document))
        ->map(function (string $label, string $document) use ($applicant): array {
            $isWord = str_ends_with(strtolower($applicant->documentPath($document)), '.docx');

            return ['label' => $label, 'url' => route($isWord ? 'applicants.word-document' : 'applicants.document', [$applicant, $document])];
        })
        ->values()
        ->concat($applicant->documents->map(fn (\App\Models\ApplicantDocument $document): array => [
            'label' => $document->name,
            'url' => route('applicants.supporting-document', [$applicant, $document]),
        ]));
@endphp
<div class="space-y-5">
    <div>
        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $applicant->jobPosition?->title }}</p>
        <p class="text-sm text-gray-600 dark:text-gray-300">
            {{ $applicant->jobPosition?->ministry?->displayName() }} · Applied {{ $applicant->created_at?->format('j F Y') }} · {{ $applicant->email }}@if ($applicant->phone) · {{ $applicant->phone }}@endif
        </p>
        @if ($files->isNotEmpty())
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($files as $file)
                    <x-filament::button tag="a" :href="$file['url']" target="_blank" color="gray" size="sm" icon="heroicon-m-document-text">Open {{ lcfirst($file['label']) }}</x-filament::button>
                @endforeach
            </div>
        @endif
    </div>
    @include('filament.applicants.workflow-progress')
    @if ($applicant->cover_letter)
        <div>
            <p class="text-sm font-semibold text-gray-950 dark:text-white">Cover letter</p>
            <p class="mt-1 max-h-60 overflow-y-auto whitespace-pre-line text-sm text-gray-700 [overflow-wrap:anywhere] dark:text-gray-300">{{ $applicant->cover_letter }}</p>
        </div>
    @endif
    @if ($applicant->form_answers)
        <div>
            <p class="mb-2 text-sm font-semibold text-gray-950 dark:text-white">Application form</p>
            @include('filament.applicants.form-answers', ['answers' => $applicant->form_answers])
        </div>
    @endif
</div>
