{{--
    A hiring workflow drawn as a flow, or one application's progress through it.
    $stages come from HiringWorkflowService::diagram() or ::progress(); $outcome is the applicant's status, if any.
--}}
@php
    $outcome ??= null;
    $typeLabels = ['position' => 'Position', 'employee' => 'Person', 'role' => 'Role'];
    $typeColors = ['position' => 'info', 'employee' => 'primary', 'role' => 'warning'];
    $stateLabels = ['current' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'skipped' => 'Not reached', 'pending' => 'To come'];
    $stateColors = ['current' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'skipped' => 'gray', 'pending' => 'gray'];
    $shortlistedAt = collect($stages)->search(fn (array $stage): bool => $stage['is_shortlisted']);
    $end = match ($outcome) {
        \App\Enums\ApplicantStatus::Rejected => ['Rejected', 'border-danger-300 bg-danger-50 text-danger-700 dark:border-danger-500/40 dark:bg-danger-500/10 dark:text-danger-300'],
        \App\Enums\ApplicantStatus::Hired => ['Accepted', 'border-success-600 bg-success-600 text-white'],
        \App\Enums\ApplicantStatus::Approved => ['Ready to accept', 'border-success-300 bg-success-50 text-success-700 dark:border-success-500/40 dark:bg-success-500/10 dark:text-success-300'],
        default => ['Can be accepted', 'border-dashed border-gray-300 text-gray-500 dark:border-white/20 dark:text-gray-400'],
    };
@endphp

<div class="space-y-3">
    <ol class="flex flex-wrap items-stretch gap-y-3">
        <li class="flex items-center">
            <div class="flex h-full items-center rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm font-semibold text-gray-950 dark:border-white/10 dark:bg-white/5 dark:text-white">Application</div>
        </li>
        @foreach ($stages as $index => $stage)
            <li class="flex items-center">
                <x-filament::icon icon="heroicon-m-arrow-right" class="mx-2 size-5 shrink-0 text-gray-400" />
                <div @class([
                    'flex h-full w-60 flex-col gap-1 rounded-xl border bg-white px-4 py-3 dark:bg-gray-900',
                    'border-gray-200 dark:border-white/10' => in_array($stage['state'], [null, 'pending'], true),
                    'border-gray-200 opacity-60 dark:border-white/10' => $stage['state'] === 'skipped',
                    'border-warning-400 ring-2 ring-warning-400/40' => $stage['state'] === 'current',
                    'border-success-400 dark:border-success-500/50' => $stage['state'] === 'approved',
                    'border-danger-400 dark:border-danger-500/50' => $stage['state'] === 'rejected',
                ])>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Stage {{ $index + 1 }}</span>
                        @if ($stage['state'])
                            <x-filament::badge size="sm" :color="$stateColors[$stage['state']] ?? 'gray'">{{ $stateLabels[$stage['state']] ?? $stage['state'] }}</x-filament::badge>
                        @elseif (isset($typeLabels[$stage['type']]))
                            <x-filament::badge size="sm" :color="$typeColors[$stage['type']]">{{ $typeLabels[$stage['type']] }}</x-filament::badge>
                        @endif
                    </div>
                    <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $stage['name'] }}</span>
                    @if ($index === $shortlistedAt)
                        <span class="flex items-center gap-1 text-xs font-medium text-primary-700 dark:text-primary-400"><x-filament::icon icon="heroicon-m-star" class="size-3.5" /> Shortlisted: details requested</span>
                    @endif
                    <span class="text-xs text-gray-700 dark:text-gray-300">{{ $stage['title'] }}@if ($stage['unit'] && $stage['type'] !== 'role')<span class="text-gray-500 dark:text-gray-400"> · {{ $stage['unit'] }}</span>@endif</span>
                    @if (! empty($stage['decided_by']))
                        <span class="text-xs text-gray-500 dark:text-gray-400">By {{ $stage['decided_by'] }}, {{ $stage['decided_at']?->format('j M Y, g:i A') }}</span>
                    @elseif ($stage['people'] && in_array($stage['state'], [null, 'current', 'pending'], true))
                        <span class="text-xs text-gray-500 dark:text-gray-400">Now: {{ implode(', ', $stage['people']) }}</span>
                    @endif
                    @if (! empty($stage['comment']))
                        <span class="mt-1 border-s-2 border-gray-200 ps-2 text-xs text-gray-600 [overflow-wrap:anywhere] dark:border-white/20 dark:text-gray-300">{{ $stage['comment'] }}</span>
                    @endif
                    @if ($stage['warning'] && in_array($stage['state'], [null, 'current', 'pending'], true))
                        <span class="text-xs font-medium text-danger-600 dark:text-danger-400">{{ $stage['warning'] }}</span>
                    @endif
                    @if (! $stage['state'] && $stage['applicant_sees'])
                        <span class="mt-auto pt-1 text-xs text-gray-500 dark:text-gray-400">Applicant sees: {{ $stage['applicant_sees'] }}</span>
                    @endif
                </div>
            </li>
        @endforeach
        <li class="flex items-center">
            <x-filament::icon icon="heroicon-m-arrow-right" class="mx-2 size-5 shrink-0 text-gray-400" />
            <div class="flex h-full items-center rounded-xl border px-4 py-3 text-sm font-semibold {{ $end[1] }}">{{ $end[0] }}</div>
        </li>
    </ol>
    @if ($outcome === null)
        <p class="text-xs text-gray-500 dark:text-gray-400">Every stage must approve, in this order. A rejection at any stage ends the application.@if ($shortlistedAt === false) No stage is marked as shortlisted, so personal details are only asked for after the last stage.@endif</p>
    @endif
</div>
