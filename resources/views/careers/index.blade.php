<x-careers.layout title="Open Positions">
    <section class="mb-10">
        <h1 class="text-3xl font-semibold tracking-tight text-stone-900 sm:text-4xl">Join our team</h1>
        <p class="mt-3 max-w-2xl text-stone-600">
            Browse our current openings and apply online. We review every application and will get back to you.
        </p>
        <p class="mt-3 text-sm text-stone-600">
            Already applied? <a href="{{ route('careers.status') }}" class="font-medium text-stone-900 underline">Check your application status</a>
        </p>
    </section>

    <form method="GET" action="{{ route('careers.index') }}" class="mb-8 flex flex-col gap-3 sm:flex-row">
        <label class="sr-only" for="search">Search openings</label>
        <input id="search" name="search" type="search" value="{{ $search }}" placeholder="Search by title or location"
               class="w-full rounded-lg border border-stone-300 bg-white px-4 py-2.5 text-sm focus:border-stone-500 focus:outline-none focus:ring-2 focus:ring-stone-200">
        <label class="sr-only" for="type">Employment type</label>
        <select id="type" name="type"
                class="rounded-lg border border-stone-300 bg-white px-4 py-2.5 text-sm focus:border-stone-500 focus:outline-none focus:ring-2 focus:ring-stone-200">
            <option value="">All types</option>
            @foreach (\App\Enums\EmploymentType::cases() as $type)
                <option value="{{ $type->value }}" @selected($employmentType === $type)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-lg bg-stone-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-stone-700">
            Search
        </button>
    </form>

    @if ($jobPositions->isEmpty())
        <div class="rounded-xl border border-dashed border-stone-300 bg-white px-6 py-16 text-center">
            <p class="font-medium text-stone-900">No open positions right now</p>
            <p class="mt-1 text-sm text-stone-500">
                @if ($search !== '' || $employmentType)
                    Try a different search, or <a href="{{ route('careers.index') }}" class="underline">see all openings</a>.
                @else
                    Please check back soon.
                @endif
            </p>
        </div>
    @else
        <p class="mb-4 text-sm text-stone-500">{{ $jobPositions->total() }} {{ Str::plural('opening', $jobPositions->total()) }}</p>

        <ul class="space-y-3">
            @foreach ($jobPositions as $jobPosition)
                <li>
                    <a href="{{ route('careers.show', $jobPosition) }}"
                       class="group block rounded-xl border border-stone-200 bg-white p-5 transition hover:border-stone-400 hover:shadow-sm">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-stone-900 group-hover:underline">{{ $jobPosition->title }}</h2>
                                <p class="mt-1 text-sm text-stone-600">
                                    {{ collect([$jobPosition->ministry?->getTranslation('name', 'en'), $jobPosition->department?->getTranslation('name', 'en'), $jobPosition->unit?->getTranslation('name', 'en'), $jobPosition->location])->filter()->join(' · ') }}
                                </p>
                            </div>
                            <span class="inline-flex shrink-0 self-start rounded-full bg-stone-100 px-3 py-1 text-xs font-medium text-stone-700">
                                {{ $jobPosition->employment_type->label() }}
                            </span>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-stone-500">
                            @if ($jobPosition->salary_range)
                                <span>{{ $jobPosition->salary_range }}</span>
                            @endif
                            @if ($jobPosition->closes_at)
                                <span>Apply by {{ $jobPosition->closes_at->format('M j, Y') }}</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="mt-8">
            {{ $jobPositions->links() }}
        </div>
    @endif
</x-careers.layout>
