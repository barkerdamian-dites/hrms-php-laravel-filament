<x-careers.layout :title="$jobPosition->title" :meta-description="Str::limit(strip_tags(Str::markdown($jobPosition->description ?: 'Apply online for '.$jobPosition->title.'.')), 155)">
    <a href="{{ route('careers.index') }}" class="text-sm font-medium text-stone-600 hover:text-stone-900">&larr; All openings</a>

    @if ($isPreview)
        <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            <strong>Preview.</strong> This opening is not taking applications, so only administrators can see this page.
        </div>
    @endif

    @if (session('application_submitted'))
        <div class="mt-4 rounded-xl border border-green-300 bg-green-50 p-5 text-green-900" role="status">
            <p class="text-lg font-semibold">Application received</p>
            <p class="mt-1 text-sm">Thank you for applying for {{ $jobPosition->title }}. We'll review your application and contact you by email.</p>
            <div class="mt-4 rounded-lg border border-green-300 bg-white p-4">
                <p class="text-sm">Your application code</p>
                <p class="mt-1 select-all font-mono text-2xl font-semibold tracking-wider">{{ session('application_submitted') }}</p>
                <p class="mt-2 text-sm">Write this down or take a screenshot. It is only shown once, and you need it with your last name to check your status.</p>
            </div>
            <p class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium">
                <a href="{{ route('careers.status') }}" class="underline">Check application status</a>
                <a href="{{ route('careers.index') }}" class="underline">See other openings</a>
            </p>
        </div>
    @endif

    <h1 class="mt-6 text-3xl font-semibold tracking-tight text-stone-900">{{ $jobPosition->title }}</h1>
    @if ($jobPosition->ministry)
        <p class="mt-2 text-stone-600">{{ collect([$jobPosition->ministry->getTranslation('name', 'en'), $jobPosition->department?->getTranslation('name', 'en'), $jobPosition->unit?->getTranslation('name', 'en')])->filter()->join(' · ') }}</p>
    @endif

    <div class="mt-6 grid gap-10 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
        <article class="[&>*:first-child]:mt-0">
            @if ($jobPosition->description)
            <section>
                <h2 class="text-lg font-semibold text-stone-900">About the role</h2>
                <div class="careers-prose mt-3 space-y-3 leading-relaxed text-stone-700 [&_a]:underline [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
                    {!! Str::markdown($jobPosition->description, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                </div>
            </section>
            @endif

            @if ($jobPosition->requirements)
                <section class="mt-8">
                    <h2 class="text-lg font-semibold text-stone-900">Requirements</h2>
                    <div class="careers-prose mt-3 space-y-3 leading-relaxed text-stone-700 [&_a]:underline [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
                        {!! Str::markdown($jobPosition->requirements, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                    </div>
                </section>
            @endif

            @foreach ($documents as $document)
                @php
                    $fileUrl = route('careers.document', [$jobPosition, $document['file']]);
                    $viewUrl = $document['is_pdf'] ? $fileUrl : route('careers.word-document', [$jobPosition, $document['file']]);
                @endphp
                <details class="group mt-6 overflow-hidden rounded-xl border border-stone-200 bg-white" @if ($loop->first) open @endif>
                    <summary class="flex cursor-pointer flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm">
                        <span @class(['rounded px-1.5 py-0.5 text-xs font-semibold text-white', 'bg-red-700' => $document['is_pdf'], 'bg-blue-700' => ! $document['is_pdf']])>{{ $document['is_pdf'] ? 'PDF' : 'Word' }}</span>
                        <span class="min-w-0 flex-1 basis-3/4 sm:basis-0 font-medium text-stone-900 [overflow-wrap:anywhere]">{{ $document['name'] }}</span>
                        <a href="{{ $viewUrl }}" target="_blank" rel="noopener" class="font-medium text-stone-600 underline hover:text-stone-900">Open in new tab</a>
                        <a href="{{ $fileUrl }}?download=1" class="font-medium text-stone-600 underline hover:text-stone-900">Download</a>
                    </summary>
                    <iframe src="{{ $viewUrl }}" title="{{ $document['name'] }}" loading="lazy" class="h-[75vh] w-full border-t border-stone-200 bg-stone-200"></iframe>
                </details>
            @endforeach
        </article>

        @unless (session('application_submitted'))
            <section id="apply" class="mt-10 scroll-mt-6 rounded-xl border border-stone-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-stone-900">Apply for this position</h2>

                @if ($errors->any())
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">
                        Please fix the highlighted fields and try again. You'll need to choose your files again.
                    </div>
                @endif

                <form method="POST" action="{{ route('careers.apply', $jobPosition) }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                    @csrf

                    <div class="hidden" aria-hidden="true">
                        <label for="website">Leave this field empty</label>
                        <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label)
                            <div>
                                <label for="{{ $field }}" class="block text-sm font-medium text-stone-700">{{ $label }}</label>
                                <input id="{{ $field }}" name="{{ $field }}" type="text" value="{{ old($field) }}" required maxlength="255"
                                       autocomplete="{{ $field === 'first_name' ? 'given-name' : 'family-name' }}"
                                       @class(['mt-1 w-full rounded-lg border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-stone-200', 'border-red-400' => $errors->has($field), 'border-stone-300' => ! $errors->has($field)])>
                                @error($field) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-stone-700">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"
                               @class(['mt-1 w-full rounded-lg border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-stone-200', 'border-red-400' => $errors->has('email'), 'border-stone-300' => ! $errors->has('email')])>
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-medium text-stone-700">Phone</label>
                        <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required maxlength="30" autocomplete="tel" placeholder="+1 264 497 1234"
                               @class(['mt-1 w-full rounded-lg border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-stone-200', 'border-red-400' => $errors->has('phone'), 'border-stone-300' => ! $errors->has('phone')])>
                        @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="resume" class="block text-sm font-medium text-stone-700">Resume</label>
                        <input id="resume" name="resume" type="file" required accept=".pdf,.doc,.docx"
                               class="mt-1 block w-full text-sm text-stone-600 file:mr-3 file:rounded-lg file:border-0 file:bg-stone-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-stone-800 hover:file:bg-stone-200">
                        <p class="mt-1 text-xs text-stone-500">PDF or Word, up to 5 MB.</p>
                        @error('resume') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="cover_letter" class="block text-sm font-medium text-stone-700">Cover letter <span class="font-normal text-stone-400">(optional)</span></label>
                        <textarea id="cover_letter" name="cover_letter" rows="5" maxlength="5000"
                                  @class(['mt-1 w-full rounded-lg border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-stone-200', 'border-red-400' => $errors->has('cover_letter'), 'border-stone-300' => ! $errors->has('cover_letter')])>{{ old('cover_letter') }}</textarea>
                        @error('cover_letter') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="cover_letter_file" class="block text-sm font-medium text-stone-700">Or upload your cover letter <span class="font-normal text-stone-400">(optional)</span></label>
                        <input id="cover_letter_file" name="cover_letter_file" type="file" accept=".pdf,.doc,.docx"
                               class="mt-1 block w-full text-sm text-stone-600 file:mr-3 file:rounded-lg file:border-0 file:bg-stone-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-stone-800 hover:file:bg-stone-200">
                        <p class="mt-1 text-xs text-stone-500">PDF or Word, up to 5 MB.</p>
                        @error('cover_letter_file') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    @if ($questions)
                        <div class="space-y-5 border-t border-stone-200 pt-5">
                            <div>
                                <h3 class="font-semibold text-stone-900">Application form</h3>
                                <p class="text-sm text-stone-500">Your answers are part of your application.</p>
                            </div>
                            @foreach ($questions as $question)
                                <x-careers.question :question="$question" />
                            @endforeach
                        </div>
                    @endif

                    <button type="submit" @disabled($isPreview) class="w-full rounded-lg bg-stone-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-stone-700 disabled:cursor-not-allowed disabled:opacity-50">
                        {{ $isPreview ? 'Applications are closed (preview)' : 'Submit application' }}
                    </button>
                </form>
            </section>
        @endunless
        </div>

        <aside class="order-first lg:order-none">
            <div class="rounded-xl border border-stone-200 bg-white p-6 lg:sticky lg:top-6">
                <h2 class="font-semibold text-stone-900">Job details</h2>
                <dl class="mt-3 space-y-3 text-sm">
                    @foreach (array_filter([
                        'Ministry / Office' => $jobPosition->ministry?->getTranslation('name', 'en'),
                        'Department' => $jobPosition->department?->getTranslation('name', 'en'),
                        'Unit' => $jobPosition->unit?->getTranslation('name', 'en'),
                        'Location' => $jobPosition->location,
                        'Employment type' => $jobPosition->employment_type->label(),
                        'Salary' => $jobPosition->salary_range,
                        'Apply by' => $jobPosition->closes_at?->format('j F Y'),
                    ]) as $label => $value)
                        <div>
                            <dt class="text-xs text-stone-500">{{ $label }}</dt>
                            <dd class="font-medium text-stone-800">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                @unless (session('application_submitted'))
                    <a href="#apply" class="mt-5 block rounded-lg bg-stone-900 px-5 py-2.5 text-center text-sm font-medium text-white hover:bg-stone-700">Apply now</a>
                @endunless
                <a href="{{ route('careers.status') }}" class="mt-4 block text-center text-sm font-medium text-stone-600 underline hover:text-stone-900">Already applied? Check your status</a>
            </div>
        </aside>
    </div>
</x-careers.layout>
