{{--
    What an approver needs before deciding a leave request: who is asking, what it does to their balance,
    their other leave and who else in the team is away on those dates.
--}}
@php
    $request ??= $getRecord();
    $summary = app(\App\Services\LeaveSummaryService::class);
    $employee = $request->employer;
    $impact = $summary->impactOf($request);
    $balances = $summary->balances($employee);
    $recent = $summary->recentRequests($employee, 5, $request->id);
    $away = $summary->colleaguesAway($employee, $request->start_at, $request->end_at);
    $unit = $impact['unit'];
    $balance = $impact['balance'];
    $typeName = $request->leaveType?->getTranslation('name', 'en') ?? 'Leave';
    $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 1), '0'), '.');
    $sameDay = $request->start_at?->isSameDay($request->end_at);
@endphp

<div class="space-y-4 text-sm">
    {{-- Who and what --}}
    <div class="flex flex-wrap items-center gap-4 rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
        @include('filament.leave.avatar', ['employee' => $employee, 'size' => 'size-14 text-lg'])
        <div class="min-w-0 flex-1">
            <p class="text-base font-semibold text-gray-950 dark:text-white">{{ $employee->getTranslation('full_name', 'en') }}</p>
            <p class="text-gray-600 dark:text-gray-300">
                {{ $employee->position?->getTranslation('name', 'en') ?? 'No position' }}
                · {{ $employee->workplace() }}
            </p>
            @if ($employee->hire_date)
                <p class="text-xs text-gray-500 dark:text-gray-400">With the government since {{ $employee->hire_date->format('j M Y') }} ({{ $employee->hire_date->diffForHumans(null, true) }})</p>
            @endif
        </div>
        <div class="rounded-lg bg-white px-4 py-2 text-right ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-xs font-medium uppercase tracking-wide text-primary-600 dark:text-primary-400">{{ $typeName }}</p>
            <p class="font-semibold text-gray-950 dark:text-white">
                {{ $request->start_at?->format('D j M') }}@unless ($sameDay) – {{ $request->end_at?->format('D j M Y') }}@else {{ $request->start_at?->format('Y') }}@endunless
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $fmt($impact['this_request']) }} {{ $unit }}</p>
        </div>
    </div>

    {{-- Effect on the balance --}}
    @if ($balance && $balance['tracked'])
        @php
            $total = max($balance['earned'] + $balance['carried'] + $balance['adjusted'], $balance['used'] + $balance['pending'], 0.1);
            $pct = fn ($value) => max(0, min(100, $value / $total * 100));
        @endphp
        <div @class([
            'rounded-xl p-4 ring-1',
            'bg-danger-50 ring-danger-200 dark:bg-danger-500/10 dark:ring-danger-500/30' => $impact['exceeds'],
            'bg-white ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10' => ! $impact['exceeds'],
        ])>
            <p class="mb-3 font-semibold text-gray-950 dark:text-white">{{ $typeName }} balance</p>
            <div class="grid grid-cols-3 gap-2 text-center">
                <div>
                    <p class="text-2xl font-bold text-gray-950 dark:text-white">{{ $fmt($balance['available']) }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $unit }} available now</p>
                </div>
                <div>
                    <p class="text-2xl font-bold text-primary-600 dark:text-primary-400">−{{ $fmt($impact['this_request']) }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">this request</p>
                </div>
                <div>
                    <p @class(['text-2xl font-bold', 'text-danger-600 dark:text-danger-400' => $impact['exceeds'], 'text-success-600 dark:text-success-400' => ! $impact['exceeds']])>{{ $fmt($impact['left_after']) }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">left if approved</p>
                </div>
            </div>

            <div class="mt-4 flex h-3 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" role="img" aria-label="Leave balance bar">
                <div class="bg-gray-400 dark:bg-gray-500" style="width: {{ $pct($balance['used']) }}%" title="Used"></div>
                <div class="bg-warning-400" style="width: {{ $pct($impact['other_pending']) }}%" title="Other pending requests"></div>
                <div class="bg-primary-500" style="width: {{ $pct($impact['this_request']) }}%" title="This request"></div>
            </div>
            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-gray-400"></span>Used {{ $fmt($balance['used']) }}</span>
                @if ($impact['other_pending'] > 0)
                    <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-warning-400"></span>Other requests waiting {{ $fmt($impact['other_pending']) }}</span>
                @endif
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-primary-500"></span>This request {{ $fmt($impact['this_request']) }}</span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-gray-100 ring-1 ring-gray-300 dark:bg-white/10"></span>Earned this period {{ $fmt($balance['earned']) }}{{ $balance['long_service'] > 0 ? ' (includes '.$fmt($balance['long_service']).' for long service)' : '' }}</span>
                @if ($balance['carried'] > 0)
                    <span>Carried over {{ $fmt($balance['carried']) }}</span>
                @endif
                @if ($balance['adjusted'] != 0)
                    <span>Adjusted by HR {{ $balance['adjusted'] > 0 ? '+' : '−' }}{{ $fmt(abs($balance['adjusted'])) }}</span>
                @endif
            </div>
            @if ($impact['exceeds'])
                <p class="mt-3 flex items-center gap-1.5 font-medium text-danger-700 dark:text-danger-400">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-4" />
                    This request is {{ $fmt(abs($impact['left_after'])) }} {{ $unit }} more than the balance.
                </p>
            @elseif ($impact['left_after_all'] < 0)
                <p class="mt-3 flex items-center gap-1.5 font-medium text-warning-700 dark:text-warning-400">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-4" />
                    Their other waiting requests would then go {{ $fmt(abs($impact['left_after_all'])) }} {{ $unit }} over the balance.
                </p>
            @endif
        </div>
    @else
        <div class="rounded-xl bg-white p-4 ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10">
            <p class="font-semibold text-gray-950 dark:text-white">{{ $typeName }} has no balance</p>
            <p class="text-gray-600 dark:text-gray-300">It is not counted against an allowance. {{ $fmt($balance['taken_this_year'] ?? 0) }} {{ $unit }} taken so far this year.</p>
        </div>
    @endif

    {{-- All balances --}}
    @if ($balances->isNotEmpty())
        <div>
            <p class="mb-2 font-semibold text-gray-950 dark:text-white">All leave this year</p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach ($balances as $row)
                    <div @class([
                        'rounded-lg p-3 ring-1',
                        'bg-primary-50 ring-primary-200 dark:bg-primary-500/10 dark:ring-primary-500/30' => $row['type_id'] === $request->leave_type_id,
                        'bg-white ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10' => $row['type_id'] !== $request->leave_type_id,
                    ])>
                        <p class="truncate text-xs font-medium text-gray-600 dark:text-gray-300">{{ $row['name'] }}</p>
                        @if ($row['tracked'])
                            <p class="text-lg font-bold text-gray-950 dark:text-white">{{ $fmt($row['available']) }} <span class="text-xs font-normal text-gray-500">{{ $row['unit'] }} left</span></p>
                            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                <div class="h-full bg-success-500" style="width: {{ $row['earned'] > 0 ? max(0, min(100, $row['available'] / $row['earned'] * 100)) : 0 }}%"></div>
                            </div>
                            <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ $fmt($row['used']) }} used · {{ $fmt($row['earned']) }} earned{{ $row['carried'] > 0 ? ' · '.$fmt($row['carried']).' carried over' : '' }}{{ $row['adjusted'] != 0 ? ' · '.($row['adjusted'] > 0 ? '+' : '−').$fmt(abs($row['adjusted'])).' adjusted' : '' }}</p>
                        @else
                            <p class="text-lg font-bold text-gray-950 dark:text-white">{{ $fmt($row['taken_this_year']) }} <span class="text-xs font-normal text-gray-500">{{ $row['unit'] }} taken</span></p>
                            <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">No allowance</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        {{-- Their other leave --}}
        <div>
            <p class="mb-2 font-semibold text-gray-950 dark:text-white">Other leave by {{ str($employee->getTranslation('full_name', 'en'))->before(' ') }}</p>
            <div class="divide-y divide-gray-950/5 rounded-lg ring-1 ring-gray-950/10 dark:divide-white/5 dark:ring-white/10">
                @forelse ($recent as $other)
                    @php $status = \App\Enums\LeaveRequestStatus::tryFrom($other->status); @endphp
                    <div class="flex items-center gap-2 px-3 py-2">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium text-gray-900 dark:text-gray-100">{{ $other->leaveType?->getTranslation('name', 'en') }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $other->start_at?->format('j M') }} – {{ $other->end_at?->format('j M Y') }} · {{ $fmt($other->duration_days) }} days</p>
                        </div>
                        <x-filament::badge :color="$status?->color() ?? 'gray'" size="sm">{{ $status?->label() ?? $other->status }}</x-filament::badge>
                    </div>
                @empty
                    <p class="px-3 py-3 text-gray-500 dark:text-gray-400">No other leave requests.</p>
                @endforelse
            </div>
        </div>

        {{-- Team cover --}}
        <div>
            <p class="mb-2 font-semibold text-gray-950 dark:text-white">Colleagues away on these dates</p>
            <div class="divide-y divide-gray-950/5 rounded-lg ring-1 ring-gray-950/10 dark:divide-white/5 dark:ring-white/10">
                @forelse ($away as $colleagueLeave)
                    @php $status = \App\Enums\LeaveRequestStatus::tryFrom($colleagueLeave->status); @endphp
                    <div class="flex items-center gap-2 px-3 py-2">
                        @include('filament.leave.avatar', ['employee' => $colleagueLeave->employer, 'size' => 'size-8 text-xs'])
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium text-gray-900 dark:text-gray-100">{{ $colleagueLeave->employer->getTranslation('full_name', 'en') }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $colleagueLeave->start_at?->format('j M') }} – {{ $colleagueLeave->end_at?->format('j M') }} · {{ $colleagueLeave->leaveType?->getTranslation('name', 'en') }}</p>
                        </div>
                        <x-filament::badge :color="$status === \App\Enums\LeaveRequestStatus::FinalApproved ? 'success' : 'warning'" size="sm">{{ $status === \App\Enums\LeaveRequestStatus::FinalApproved ? 'Approved' : 'Requested' }}</x-filament::badge>
                    </div>
                @empty
                    <p class="flex items-center gap-1.5 px-3 py-3 text-success-700 dark:text-success-400">
                        <x-filament::icon icon="heroicon-m-check-circle" class="size-4" />
                        Nobody else in the team is away.
                    </p>
                @endforelse
            </div>
        </div>
    </div>
</div>
