<x-careers.layout :title="$jobPosition->title" :meta-description="Str::limit(strip_tags(Str::markdown($jobPosition->description)), 155)">
    <a href="{{ route('careers.index') }}" class="text-sm font-medium text-stone-600 hover:text-stone-900">&larr; All openings</a>

    <div class="mt-6 grid gap-10 lg:grid-cols-5">
        <article class="lg:col-span-3">
            <h1 class="text-3xl font-semibold tracking-tight text-stone-900">{{ $jobPosition->title }}</h1>

            <dl class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm text-stone-600">
                @if ($jobPosition->department?->ministry)
                    <div><dt class="sr-only">Ministry</dt><dd class="font-medium text-stone-800">{{ $jobPosition->department->ministry->getTranslation('name', 'en') }}</dd></div>
                @endif
                @if ($jobPosition->department)
                    <div><dt class="sr-only">Department</dt><dd>{{ $jobPosition->department->getTranslation('name', 'en') }}</dd></div>
                @endif
                @if ($jobPosition->location)
                    <div><dt class="sr-only">Location</dt><dd>{{ $jobPosition->location }}</dd></div>
                @endif
                <div><dt class="sr-only">Employment type</dt><dd>{{ $jobPosition->employment_type->label() }}</dd></div>
                @if ($jobPosition->salary_range)
                    <div><dt class="sr-only">Salary</dt><dd>{{ $jobPosition->salary_range }}</dd></div>
                @endif
                @if ($jobPosition->closes_at)
                    <div><dt class="sr-only">Closing date</dt><dd>Apply by {{ $jobPosition->closes_at->format('M j, Y') }}</dd></div>
                @endif
            </dl>

            <section class="mt-8">
                <h2 class="text-lg font-semibold text-stone-900">About the role</h2>
                <div class="careers-prose mt-3 space-y-3 leading-relaxed text-stone-700 [&_a]:underline [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
                    {!! Str::markdown($jobPosition->description, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                </div>
            </section>

            @if ($jobPosition->requirements)
                <section class="mt-8">
                    <h2 class="text-lg font-semibold text-stone-900">Requirements</h2>
                    <div class="careers-prose mt-3 space-y-3 leading-relaxed text-stone-700 [&_a]:underline [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
                        {!! Str::markdown($jobPosition->requirements, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                    </div>
                </section>
            @endif
        </article>

        <aside class="lg:col-span-2">
            <div id="apply" class="rounded-xl border border-stone-200 bg-white p-6 lg:sticky lg:top-6">
                @if (session('application_submitted'))
                    <div class="text-center" role="status">
                        <p class="text-lg font-semibold text-stone-900">Application received</p>
                        <p class="mt-2 text-sm text-stone-600">
                            Thank you for applying for {{ $jobPosition->title }}. We'll review your application and contact you by email.
                        </p>
                        <a href="{{ route('careers.index') }}" class="mt-5 inline-block text-sm font-medium underline">See other openings</a>
                    </div>
                @else
                    <h2 class="text-lg font-semibold text-stone-900">Apply for this position</h2>

                    @if ($errors->any())
                        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">
                            Please fix the highlighted fields and try again.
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
                            <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required maxlength="30" autocomplete="tel" placeholder="+964 750 123 4567"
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

                        <button type="submit" class="w-full rounded-lg bg-stone-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-stone-700">
                            Submit application
                        </button>
                    </form>
                @endif
            </div>
        </aside>
    </div>
</x-careers.layout>
