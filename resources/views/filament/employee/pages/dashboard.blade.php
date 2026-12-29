<x-filament-panels::page>
    @php
        $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 1), '0'), '.');
        $card = 'rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10';
        $firstName = str($employee->getTranslation('full_name', 'en'))->before(' ');
    @endphp

    <div class="space-y-6">
        {{-- Hero: who is signed in --}}
        <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-primary-600 to-primary-800 p-6 text-white shadow-md">
            <div class="pointer-events-none absolute -right-16 -top-16 size-64 rounded-full bg-white/10"></div>
            <div class="pointer-events-none absolute -bottom-24 right-32 size-56 rounded-full bg-white/5"></div>
            <div class="relative flex flex-wrap items-center gap-5">
                @include('filament.leave.avatar', ['employee' => $employee, 'size' => 'size-20 text-2xl', 'onDark' => true])
                <div class="min-w-0 flex-1">
                    <p class="text-sm text-primary-100">{{ $greeting }},</p>
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $employee->getTranslation('full_name', 'en') }}</h1>
                    <p class="mt-1 text-primary-100">
                        {{ $employee->position?->getTranslation('name', 'en') ?? 'No position' }}
                        · {{ $employee->department?->getTranslation('name', 'en') ?? ($employee->ministry?->getTranslation('name', 'en').' office') }}
                    </p>
                    <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-medium">
                        @if ($clock['on_leave'])
                            <x-filament::icon icon="heroicon-m-sun" class="size-4" /> On {{ $clock['on_leave'] }} today
                        @elseif ($clock['clocked_in'])
                            <span class="size-2 rounded-full bg-success-400"></span> Clocked in since {{ $clock['since'] }}
                        @else
                            <span class="size-2 rounded-full bg-gray-300"></span> Not clocked in
                        @endif
                        · {{ now()->format('l, j F') }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ \App\Filament\Employee\Pages\SubmitLeaveRequest::getUrl() }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-4 py-2 text-sm font-semibold text-primary-700 shadow-sm transition hover:bg-primary-50">
                        <x-filament::icon icon="heroicon-m-calendar-days" class="size-4" /> Request leave
                    </a>
                    <a href="{{ \App\Filament\Employee\Pages\ClockAttendance::getUrl() }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white/15 px-4 py-2 text-sm font-semibold text-white ring-1 ring-white/30 transition hover:bg-white/25">
                        <x-filament::icon icon="heroicon-m-clock" class="size-4" /> {{ $clock['clocked_in'] ? 'Clock out' : 'Clock in' }}
                    </a>
                </div>
            </div>
        </section>

        {{-- Managers: what is waiting on them --}}
        @if ($manager)
            <section class="rounded-2xl bg-amber-50/70 p-5 ring-1 ring-amber-200 dark:bg-amber-500/5 dark:ring-amber-400/20">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="flex items-center gap-2 text-lg font-semibold text-gray-950 dark:text-white">
                        <x-filament::icon icon="heroicon-m-briefcase" class="size-5 text-amber-600 dark:text-amber-400" />
                        Management
                    </h2>
                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $manager['team_size'] }} {{ str('person')->plural($manager['team_size']) }} report to you</p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 {{ $manager['hiring_count'] > 0 ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }}">
                    @foreach ([
                        ['Leave to approve', $manager['leave_count'], 'heroicon-m-calendar-days', $manager['leave_url'], $manager['leave_count'] > 0],
                        ['Employment actions', $manager['action_count'], 'heroicon-m-clipboard-document-check', $manager['actions_url'], $manager['action_count'] > 0],
                        ...($manager['hiring_count'] > 0 ? [['Job applications', $manager['hiring_count'], 'heroicon-m-user-plus', $manager['hiring_url'], true]] : []),
                        ['Team away today', $manager['away_today']->count(), 'heroicon-m-sun', null, false],
                        ['Dates coming up', $manager['reminders']->count(), 'heroicon-m-bell-alert', null, false],
                    ] as [$label, $count, $icon, $url, $urgent])
                        <a @if ($url) href="{{ $url }}" @endif @class([
                            'flex items-center gap-3 rounded-xl bg-white p-4 shadow-xs ring-1 transition dark:bg-gray-900',
                            'ring-amber-300 hover:ring-amber-500 dark:ring-amber-400/40' => $urgent,
                            'ring-gray-950/5 dark:ring-white/10' => ! $urgent,
                            'hover:shadow-md' => $url,
                        ])>
                            <span @class([
                                'flex size-10 items-center justify-center rounded-lg',
                                'bg-amber-500 text-white' => $urgent,
                                'bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400' => ! $urgent,
                            ])><x-filament::icon :icon="$icon" class="size-5" /></span>
                            <span>
                                <span class="block text-2xl font-bold leading-none text-gray-950 dark:text-white">{{ $count }}</span>
                                <span class="text-xs text-gray-600 dark:text-gray-300">{{ $label }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    {{-- Approvals waiting --}}
                    <div class="{{ $card }} !p-0">
                        <p class="border-b border-gray-950/5 px-4 py-3 text-sm font-semibold text-gray-950 dark:border-white/10 dark:text-white">Waiting for your decision</p>
                        <div class="divide-y divide-gray-950/5 dark:divide-white/5">
                            @foreach ($manager['leave_waiting'] as $leave)
                                <a href="{{ $manager['leave_url'] }}" class="flex items-center gap-3 px-4 py-2.5 transition hover:bg-gray-50 dark:hover:bg-white/5">
                                    @include('filament.leave.avatar', ['employee' => $leave->employer, 'size' => 'size-8 text-xs'])
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{{ $leave->employer->getTranslation('full_name', 'en') }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $leave->leaveType?->getTranslation('name', 'en') }} · {{ $leave->start_at?->format('j M') }} – {{ $leave->end_at?->format('j M') }} · {{ $fmt($leave->duration_days) }} days</span>
                                    </span>
                                    <x-filament::badge color="warning" size="sm">Leave</x-filament::badge>
                                </a>
                            @endforeach
                            @foreach ($manager['action_waiting'] as $action)
                                <a href="{{ $manager['actions_url'] }}" class="flex items-center gap-3 px-4 py-2.5 transition hover:bg-gray-50 dark:hover:bg-white/5">
                                    @include('filament.leave.avatar', ['employee' => $action->employer, 'size' => 'size-8 text-xs'])
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{{ $action->employer->getTranslation('full_name', 'en') }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $action->type?->label() }} · from {{ $action->effective_from?->format('j M Y') }}</span>
                                    </span>
                                    <x-filament::badge color="info" size="sm">Action</x-filament::badge>
                                </a>
                            @endforeach
                            @foreach ($manager['hiring_waiting'] as $applicant)
                                <a href="{{ $manager['hiring_url'] }}" class="flex items-center gap-3 px-4 py-2.5 transition hover:bg-gray-50 dark:hover:bg-white/5">
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400"><x-filament::icon icon="heroicon-m-user-plus" class="size-4" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{{ $applicant->full_name }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $applicant->jobPosition?->title }} · {{ $applicant->currentApproval()?->name }}</span>
                                    </span>
                                    <x-filament::badge color="success" size="sm">Application</x-filament::badge>
                                </a>
                            @endforeach
                            @if ($manager['leave_waiting']->isEmpty() && $manager['action_waiting']->isEmpty() && $manager['hiring_waiting']->isEmpty())
                                <p class="flex items-center gap-2 px-4 py-4 text-sm text-success-700 dark:text-success-400">
                                    <x-filament::icon icon="heroicon-m-check-badge" class="size-5" /> You're all caught up.
                                </p>
                            @endif
                        </div>
                    </div>

                    {{-- Team calendar and reminders --}}
                    <div class="{{ $card }} !p-0">
                        <p class="border-b border-gray-950/5 px-4 py-3 text-sm font-semibold text-gray-950 dark:border-white/10 dark:text-white">Your team: next two weeks</p>
                        <div class="divide-y divide-gray-950/5 dark:divide-white/5">
                            @foreach ($manager['away_today'] as $leave)
                                <div class="flex items-center gap-3 px-4 py-2.5">
                                    @include('filament.leave.avatar', ['employee' => $leave->employer, 'size' => 'size-8 text-xs'])
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block truncate font-medium text-gray-900 dark:text-gray-100">{{ $leave->employer->getTranslation('full_name', 'en') }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $leave->leaveType?->getTranslation('name', 'en') }} until {{ $leave->end_at?->format('D j M') }}</span>
                                    </span>
                                    <x-filament::badge color="danger" size="sm">Away today</x-filament::badge>
                                </div>
                            @endforeach
                            @foreach ($manager['upcoming'] as $leave)
                                @php $approved = $leave->status === \App\Enums\LeaveRequestStatus::FinalApproved->value; @endphp
                                <div class="flex items-center gap-3 px-4 py-2.5">
                                    @include('filament.leave.avatar', ['employee' => $leave->employer, 'size' => 'size-8 text-xs'])
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block truncate font-medium text-gray-900 dark:text-gray-100">{{ $leave->employer->getTranslation('full_name', 'en') }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $leave->leaveType?->getTranslation('name', 'en') }} · {{ $leave->start_at?->format('D j M') }} – {{ $leave->end_at?->format('D j M') }}</span>
                                    </span>
                                    <x-filament::badge :color="$approved ? 'success' : 'gray'" size="sm">{{ $approved ? 'Approved' : 'Requested' }}</x-filament::badge>
                                </div>
                            @endforeach
                            @foreach ($manager['reminders'] as $reminder)
                                <div class="flex items-center gap-3 px-4 py-2.5">
                                    @include('filament.leave.avatar', ['employee' => $reminder['employee'], 'size' => 'size-8 text-xs'])
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block truncate font-medium text-gray-900 dark:text-gray-100">{{ $reminder['employee']->getTranslation('full_name', 'en') }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $reminder['label'] }} {{ $reminder['date']->format('D j M Y') }} ({{ $reminder['date']->diffForHumans() }})</span>
                                    </span>
                                    <x-filament::badge :color="$reminder['tone']" size="sm">{{ $reminder['label'] }}</x-filament::badge>
                                </div>
                            @endforeach
                            @if ($manager['away_today']->isEmpty() && $manager['upcoming']->isEmpty() && $manager['reminders']->isEmpty())
                                <p class="px-4 py-4 text-sm text-gray-500 dark:text-gray-400">No leave or key dates coming up for your team.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
        @endif

        <div class="grid gap-6 lg:grid-cols-5">
            {{-- Annual leave donut --}}
            <section class="{{ $card }} lg:col-span-2">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ $annual['name'] ?? 'Annual leave' }}</h2>
                @if ($annual)
                    @php
                        $taken = max(0, $annual['used']);
                        $pending = max(0, min($annual['pending'], max(0, $annual['available'])));
                        $remaining = max(0, $annual['available'] - $pending);
                        $total = max($taken + $pending + $remaining, 0.0001);
                        $circumference = 2 * M_PI * 42;
                        $segments = [
                            ['value' => $taken, 'class' => 'text-primary-600 dark:text-primary-500', 'label' => 'Taken', 'dot' => 'bg-primary-600'],
                            ['value' => $pending, 'class' => 'text-warning-400', 'label' => 'Pending', 'dot' => 'bg-warning-400'],
                            ['value' => $remaining, 'class' => 'text-success-500', 'label' => 'Remaining', 'dot' => 'bg-success-500'],
                        ];
                        $offset = 0;
                    @endphp
                    <p class="text-xs text-gray-500 dark:text-gray-400">This leave year · {{ $fmt($annual['earned']) }} {{ $annual['unit'] }} earned{{ $annual['long_service'] > 0 ? ', including '.$fmt($annual['long_service']).' for long service' : '' }}{{ $annual['adjusted'] != 0 ? ' · adjusted by HR '.($annual['adjusted'] > 0 ? '+' : '−').$fmt(abs($annual['adjusted'])) : '' }}</p>
                    <div class="mt-4 flex flex-col items-center gap-5">
                        <div class="relative size-44 shrink-0">
                            <svg viewBox="0 0 100 100" class="size-full -rotate-90">
                                <circle cx="50" cy="50" r="42" fill="none" stroke-width="12" class="stroke-gray-100 dark:stroke-white/10" />
                                @foreach ($segments as $segment)
                                    @if ($segment['value'] > 0)
                                        @php $length = $segment['value'] / $total * $circumference; @endphp
                                        <circle cx="50" cy="50" r="42" fill="none" stroke="currentColor" stroke-width="12"
                                            class="{{ $segment['class'] }}"
                                            stroke-dasharray="{{ $length }} {{ $circumference - $length }}"
                                            stroke-dashoffset="{{ -$offset }}">
                                            <title>{{ $segment['label'] }}: {{ $fmt($segment['value']) }} {{ $annual['unit'] }}</title>
                                        </circle>
                                        @php $offset += $length; @endphp
                                    @endif
                                @endforeach
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center">
                                <span class="text-3xl font-bold text-gray-950 dark:text-white">{{ $fmt($remaining) }}</span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $annual['unit'] }} left</span>
                            </div>
                        </div>
                        <ul class="grid w-full grid-cols-3 gap-2 text-center text-sm">
                            @foreach ($segments as $segment)
                                <li>
                                    <span class="flex items-center justify-center gap-1.5 text-xs text-gray-600 dark:text-gray-300"><span class="size-2.5 shrink-0 rounded-full {{ $segment['dot'] }}"></span>{{ $segment['label'] }}</span>
                                    <span class="block text-lg font-semibold text-gray-950 dark:text-white">{{ $fmt($segment['value']) }} <span class="text-xs font-normal text-gray-500">{{ $annual['unit'] }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">No annual leave allowance is set up for you yet.</p>
                @endif

                @if ($balances->isNotEmpty())
                    <div class="mt-5 space-y-3 border-t border-gray-950/5 pt-4 dark:border-white/10">
                        @foreach ($balances as $row)
                            <div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-700 dark:text-gray-200">{{ $row['name'] }}</span>
                                    <span class="font-medium text-gray-950 dark:text-white">
                                        {{ $row['tracked'] ? $fmt($row['available']).' '.$row['unit'].' left' : $fmt($row['taken_this_year']).' '.$row['unit'].' taken' }}
                                    </span>
                                </div>
                                @if ($row['tracked'] && $row['earned'] > 0)
                                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                        <div class="h-full rounded-full bg-primary-500" style="width: {{ max(0, min(100, $row['available'] / $row['earned'] * 100)) }}%"></div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Recent and open requests --}}
            <section class="{{ $card }} lg:col-span-3 !p-0">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-950/5 px-5 py-4 dark:border-white/10">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">My leave requests</h2>
                    <div class="flex items-center gap-4 whitespace-nowrap">
                        <a href="{{ \App\Filament\Employee\Pages\SubmitLeaveRequest::getUrl() }}" class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">New request</a>
                        <a href="{{ \App\Filament\Employee\Pages\LeaveHistory::getUrl() }}" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium text-gray-700 ring-1 ring-gray-950/10 transition hover:bg-gray-50 dark:text-gray-200 dark:ring-white/20 dark:hover:bg-white/5">
                            <x-filament::icon icon="heroicon-m-list-bullet" class="size-4" /> Full history
                        </a>
                    </div>
                </div>
                <div class="divide-y divide-gray-950/5 dark:divide-white/5">
                    @forelse ($requests as $leave)
                        @php $status = \App\Enums\LeaveRequestStatus::tryFrom($leave->status); @endphp
                        <div class="flex items-center gap-4 px-5 py-3">
                            <div class="flex w-12 shrink-0 flex-col items-center rounded-lg bg-gray-50 py-1 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                                <span class="text-[10px] font-semibold uppercase text-primary-600 dark:text-primary-400">{{ $leave->start_at?->format('M') }}</span>
                                <span class="text-lg font-bold leading-none text-gray-950 dark:text-white">{{ $leave->start_at?->format('j') }}</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-gray-900 dark:text-gray-100">{{ $leave->leaveType?->getTranslation('name', 'en') }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $leave->start_at?->format('D j M') }} – {{ $leave->end_at?->format('D j M Y') }} · {{ $fmt($leave->duration_days) }} days</p>
                            </div>
                            <x-filament::badge :color="$status?->color() ?? 'gray'">{{ $status?->label() ?? $leave->status }}</x-filament::badge>
                        </div>
                    @empty
                        <div class="px-5 py-10 text-center">
                            <x-filament::icon icon="heroicon-o-calendar" class="mx-auto size-10 text-gray-300 dark:text-gray-600" />
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">You haven't requested any leave yet.</p>
                        </div>
                    @endforelse
                </div>
                @if ($requests->isNotEmpty())
                    <p class="border-t border-gray-950/5 px-5 py-2 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">Open requests first, then your most recent.</p>
                @endif
            </section>
        </div>

        {{-- In the office today --}}
        <section class="{{ $card }}">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">Who's in today · {{ $office['unit'] }}</h2>
                <div class="flex gap-3 text-xs text-gray-600 dark:text-gray-300">
                    <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-success-500"></span>{{ $office['in']->count() }} in</span>
                    <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-danger-500"></span>{{ $office['away']->count() }} on leave</span>
                    <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-gray-300 dark:bg-gray-600"></span>{{ $office['not_in']->count() }} not clocked in</span>
                </div>
            </div>
            @if ($office['in']->count() + $office['away']->count() + $office['not_in']->count() > 0)
                @php $total = max(1, $office['in']->count() + $office['away']->count() + $office['not_in']->count()); @endphp
                <div class="mb-4 flex h-2.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                    <div class="bg-success-500" style="width: {{ $office['in']->count() / $total * 100 }}%"></div>
                    <div class="bg-danger-500" style="width: {{ $office['away']->count() / $total * 100 }}%"></div>
                </div>
                <div class="grid gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([['in', 'In the office', 'bg-success-500'], ['away', 'On leave', 'bg-danger-500'], ['not_in', 'Not clocked in', 'bg-gray-300 dark:bg-gray-600']] as [$key, $label, $dot])
                        <div>
                            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $label }}</p>
                            <div class="space-y-2">
                                @forelse ($office[$key] as $person)
                                    <div class="flex items-center gap-2.5">
                                        <span class="relative">
                                            @include('filament.leave.avatar', ['employee' => $person, 'size' => 'size-8 text-xs'])
                                            <span class="absolute -bottom-0.5 -right-0.5 size-3 rounded-full ring-2 ring-white dark:ring-gray-900 {{ $dot }}"></span>
                                        </span>
                                        <span class="min-w-0 text-sm">
                                            <span class="block truncate font-medium text-gray-900 dark:text-gray-100">{{ $person->getTranslation('full_name', 'en') }}@if ($person->is($employee)) <span class="text-xs font-normal text-gray-500">(you)</span>@endif</span>
                                            <span class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $key === 'away' ? $person->away_reason : $person->position?->getTranslation('name', 'en') }}</span>
                                        </span>
                                    </div>
                                @empty
                                    <p class="text-sm text-gray-400 dark:text-gray-500">Nobody</p>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-gray-500 dark:text-gray-400">No colleagues to show.</p>
            @endif
        </section>

        {{-- Upcoming public holidays --}}
        <section class="{{ $card }}">
            <h2 class="mb-4 text-base font-semibold text-gray-950 dark:text-white">Upcoming holidays</h2>
            @if ($holidays->isNotEmpty())
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($holidays as $holiday)
                        <div @class([
                            'flex items-center gap-3 rounded-xl p-3 ring-1',
                            'bg-primary-50 ring-primary-200 dark:bg-primary-500/10 dark:ring-primary-500/30' => $loop->first,
                            'ring-gray-950/5 dark:ring-white/10' => ! $loop->first,
                        ])>
                            <div class="flex w-12 shrink-0 flex-col items-center rounded-lg bg-white py-1 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                                <span class="text-[10px] font-semibold uppercase text-primary-600 dark:text-primary-400">{{ $holiday->date->format('M') }}</span>
                                <span class="text-lg font-bold leading-none text-gray-950 dark:text-white">{{ $holiday->date->format('j') }}</span>
                            </div>
                            <div class="min-w-0">
                                <p class="font-medium text-gray-900 dark:text-gray-100">{{ $holiday->getTranslation('name', 'en') }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $holiday->date->format($holiday->date->isCurrentYear() ? 'l' : 'l, j M Y') }} ·
                                    {{ match (true) {
                                        $holiday->date->isToday() => 'today',
                                        $holiday->date->isTomorrow() => 'tomorrow',
                                        default => 'in '.(int) today()->diffInDays($holiday->date).' days',
                                    } }}
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-gray-500 dark:text-gray-400">No upcoming holidays have been added yet.</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
