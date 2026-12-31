@php
    use App\Enums\EmergencyContactRelation;
    use App\Enums\Gender;
    use App\Enums\MaritalStatus;

    $needsDetails = ! $applicant->details_submitted_at;
    $documents = $applicant->outstandingDocuments();
    $instructions = $applicant->documentInstructions();
@endphp

<x-careers.layout title="Your details and documents">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-semibold tracking-tight text-stone-900">Your details and documents</h1>
        <p class="mt-2 text-stone-600">{{ $applicant->full_name }} · {{ $applicant->jobPosition?->title }}</p>

        @if (session('details_saved'))
            <div class="mt-5 rounded-lg border border-green-300 bg-green-50 p-4 text-sm text-green-900" role="status">
                <strong>Received, thank you.</strong>
                @if ($documents) You can come back with your last name and code to send the rest. @endif
            </div>
        @endif
        @if ($errors->any())
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">Please fix the highlighted fields and try again. You'll need to choose your files again.</div>
        @endif

        @if (! $needsDetails && ! $documents)
            <p class="mt-6 rounded-xl border border-stone-200 bg-white p-6 text-stone-700">We have everything we need from you. To correct something you sent, please contact the HR office.</p>
        @else
            <form method="POST" action="{{ route('careers.store-details') }}" enctype="multipart/form-data" class="mt-6 space-y-8 rounded-xl border border-stone-200 bg-white p-6">
                @csrf
                @if ($needsDetails)
                    <section class="space-y-4">
                        <div>
                            <h2 class="text-lg font-semibold text-stone-900">Personal details</h2>
                            <p class="text-sm text-stone-500">Needed to set up your employee record if you are accepted. Check them before sending: you can't change them here afterwards.</p>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-careers.field name="date_of_birth" label="Date of birth" type="date" autocomplete="bday" />
                            <x-careers.field name="genre" label="Sex" :options="Gender::labels()" />
                            <x-careers.field name="marital_status" label="Marital status" :options="MaritalStatus::labels()" />
                            <x-careers.field name="phone_number_2" label="Second phone" type="tel" maxlength="20" :required="false" />
                        </div>
                    </section>
                    @foreach (['Emergency contact', 'Second emergency contact'] as $index => $heading)
                        <section class="space-y-4 border-t border-stone-200 pt-6">
                            <h2 class="text-lg font-semibold text-stone-900">{{ $heading }} @if ($index)<span class="text-sm font-normal text-stone-500">(optional)</span>@endif</h2>
                            <div class="grid gap-4 sm:grid-cols-3">
                                <x-careers.field name="emergency_contact.{{ $index }}.name" label="Name" maxlength="255" :required="$index === 0" />
                                <x-careers.field name="emergency_contact.{{ $index }}.relation" label="Relationship" :options="EmergencyContactRelation::labels()" :required="$index === 0" />
                                <x-careers.field name="emergency_contact.{{ $index }}.phone" label="Phone" type="tel" maxlength="20" :required="$index === 0" />
                            </div>
                        </section>
                    @endforeach
                @endif
                @if ($documents)
                    <section @class(['space-y-4', 'border-t border-stone-200 pt-6' => $needsDetails])>
                        <div>
                            <h2 class="text-lg font-semibold text-stone-900">Additional documents</h2>
                            @if ($instructions) <p class="mt-1 whitespace-pre-line text-sm text-stone-600 [overflow-wrap:anywhere]">{{ $instructions }}</p> @endif
                            @error('documents') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        @if ($applicant->documents->isNotEmpty())
                            <p class="text-sm text-green-800">Already received: {{ $applicant->documents->pluck('name')->implode(', ') }}</p>
                        @endif
                        @foreach ($documents as $index => $document)
                            <x-careers.field name="documents.{{ $index }}" :label="$document" type="file" accept=".pdf,.jpg,.jpeg,.png" :required="false" optional-text="required, can follow later" help="PDF, JPG or PNG, up to 5 MB." />
                        @endforeach
                    </section>
                @endif
                <button type="submit" class="w-full rounded-lg bg-stone-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-stone-700">Send</button>
            </form>
        @endif
        <a href="{{ route('careers.status') }}" class="mt-5 inline-block text-sm font-medium underline">Back to application status</a>
    </div>
</x-careers.layout>
