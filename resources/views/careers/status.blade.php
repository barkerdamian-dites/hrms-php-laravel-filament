@php
    use App\Enums\ApplicantStatus;

    $steps = [ApplicantStatus::New, ApplicantStatus::Screening, ApplicantStatus::Interview, ApplicantStatus::Offer];
    $input = 'mt-1 w-full rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-stone-200';
@endphp

<x-careers.layout title="Application status">
    <div class="mx-auto max-w-xl">
        <h1 class="text-3xl font-semibold tracking-tight text-stone-900">Application status</h1>

        @if ($applicant)
            @php
                $status = $applicant->status;
                $current = $status === ApplicantStatus::Approved ? count($steps) : array_search($status, $steps, true);
            @endphp
            <section class="mt-6 rounded-xl border border-stone-200 bg-white p-6" role="status">
                <p class="text-sm text-stone-500">{{ $applicant->full_name }} · {{ $applicant->reference }}</p>
                <h2 class="mt-1 text-lg font-semibold text-stone-900">{{ $applicant->jobPosition->title }}</h2>
                @if ($applicant->jobPosition->ministry)
                    <p class="text-sm text-stone-600">{{ $applicant->jobPosition->ministry->getTranslation('name', 'en') }}</p>
                @endif

                <div @class([
                    'mt-5 rounded-lg border p-4',
                    'border-green-300 bg-green-50 text-green-900' => $status === ApplicantStatus::Hired,
                    'border-stone-300 bg-stone-50 text-stone-800' => $status !== ApplicantStatus::Hired,
                ])>
                    <p class="font-semibold">{{ $status->publicLabel() }}</p>
                    <p class="mt-1 text-sm">{{ $status->publicDescription() }}</p>
                </div>

                @if ($current !== false)
                    <ol class="mt-5 grid grid-cols-4 gap-2">
                        @foreach ($steps as $index => $step)
                            <li @if ($index === $current) aria-current="step" @endif>
                                <span @class(['block h-1.5 rounded-full', 'bg-stone-900' => $index <= $current, 'bg-stone-200' => $index > $current])></span>
                                <span @class(['mt-1.5 block text-xs', 'font-semibold text-stone-900' => $index === $current, 'text-stone-500' => $index !== $current])>{{ $step->publicLabel() }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($applicant->canSupplyDetails())
                    <div class="mt-5 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950">
                        @if ($outstanding = $applicant->outstandingDetails())
                            <p class="font-semibold">You have been shortlisted. We need more from you.</p>
                            @unless ($applicant->details_submitted_at)
                                <h3 class="mt-4 text-sm font-semibold">Personal details</h3>
                                <p class="mt-1 text-sm">Fill in a short form with your personal details and an emergency contact.</p>
                            @endunless
                            @if ($applicant->outstandingDocuments())
                                <h3 class="mt-4 text-sm font-semibold">Additional documents to upload</h3>
                                @if ($instructions = $applicant->documentInstructions())
                                    <p class="mt-1 whitespace-pre-line text-sm [overflow-wrap:anywhere]">{{ $instructions }}</p>
                                @endif
                                <ul class="mt-2 list-disc ps-5 text-sm">
                                    @foreach ($applicant->required_documents as $document)
                                        <li>{{ $document }} @if ($applicant->documents->contains('name', $document))<span class="font-medium text-green-800">(received)</span>@endif</li>
                                    @endforeach
                                </ul>
                            @endif
                            <a href="{{ route('careers.details') }}" class="mt-4 inline-block rounded-lg bg-stone-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-stone-700">{{ match (true) {
                                ! $applicant->outstandingDocuments() => 'Complete your details',
                                $applicant->details_submitted_at !== null => 'Upload documents',
                                default => 'Complete your details and upload documents',
                            } }}</a>
                        @else
                            <p class="font-semibold">You have been shortlisted.</p>
                            <p class="mt-1 text-sm">We have received your details and documents. There is nothing more to send.</p>
                        @endif
                    </div>
                @endif

                <p class="mt-5 text-sm text-stone-500">Applied on {{ $applicant->created_at->format('j F Y') }}</p>
            </section>
            <a href="{{ route('careers.status') }}" class="mt-5 inline-block text-sm font-medium underline">Check another application</a>
        @else
            <p class="mt-3 text-stone-600">Enter your last name and the code you were given when you applied.</p>

            <form method="POST" action="{{ route('careers.check-status') }}" class="mt-6 space-y-4 rounded-xl border border-stone-200 bg-white p-6">
                @csrf
                @error('lookup')
                    <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</div>
                @enderror
                <div>
                    <label for="last_name" class="block text-sm font-medium text-stone-700">Last name</label>
                    <input id="last_name" name="last_name" type="text" value="{{ old('last_name') }}" required maxlength="255" autocomplete="family-name" class="{{ $input }}">
                    @error('last_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="code" class="block text-sm font-medium text-stone-700">Application code</label>
                    <input id="code" name="code" type="text" value="{{ old('code') }}" required maxlength="30" autocomplete="off" spellcheck="false" placeholder="ABCDE-23456" class="{{ $input }} font-mono uppercase placeholder:text-stone-400">
                    @error('code') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="w-full rounded-lg bg-stone-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-stone-700">Check status</button>
            </form>
        @endif
    </div>
</x-careers.layout>
