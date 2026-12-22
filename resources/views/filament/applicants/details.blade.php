{{-- What a shortlisted applicant supplied, for admins who manage applicants. --}}
@php
    $details = $applicant->personal_details ?? [];
    $rows = $details ? array_filter([
        'Date of birth' => \Illuminate\Support\Carbon::parse($details['date_of_birth'])->format('j F Y'),
        'Sex' => \App\Enums\Gender::tryFrom($details['genre'])?->label(),
        'Marital status' => \App\Enums\MaritalStatus::tryFrom($details['marital_status'])?->label(),
        'Second phone' => $details['phone_number_2'] ?? null,
        ...collect($details['emergency_contact'] ?? [])->mapWithKeys(fn (array $contact, int $index): array => [
            'Emergency contact '.($index + 1) => $contact['name'].' ('.(\App\Enums\EmergencyContactRelation::tryFrom($contact['relation'])?->label() ?? $contact['relation']).') · '.$contact['phone'],
        ])->all(),
    ]) : [];
@endphp
<div class="space-y-5 text-sm">
    @if ($rows)
        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($rows as $label => $value)
                <div>
                    <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                    <dd class="font-medium text-gray-950 [overflow-wrap:anywhere] dark:text-white">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @else
        <p class="text-gray-600 dark:text-gray-300">Personal details have not been filled in yet.</p>
    @endif
    <ul class="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-white/10 dark:border-white/10">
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
</div>
