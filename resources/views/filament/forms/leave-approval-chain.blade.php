@php
    /**
     * @var array{
     *     employee: string,
     *     custom: bool,
     *     steps: array<int, array{type: string, title: string, unit: ?string, people: array<int, string>, missing: bool}>,
     *     finals: array<int, array{kind: string, title: string, unit: ?string, people: array<int, string>, missing: bool, types: array<int, string>}>,
     *     fallback: ?string,
     * } $chain
     */
    $typeLabels = ['position' => 'Position', 'unit_head' => 'Unit head', 'employee' => 'Person', 'role' => 'Role'];
    $typeClasses = [
        'position' => 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-400/10 dark:text-sky-300 dark:ring-sky-400/30',
        'unit_head' => 'bg-teal-50 text-teal-700 ring-teal-600/20 dark:bg-teal-400/10 dark:text-teal-300 dark:ring-teal-400/30',
        'employee' => 'bg-violet-50 text-violet-700 ring-violet-600/20 dark:bg-violet-400/10 dark:text-violet-300 dark:ring-violet-400/30',
        'role' => 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-400/30',
    ];
    $arrow = '<svg class="mx-2 size-5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 10a.75.75 0 0 1 .75-.75h10.638L10.23 5.29a.75.75 0 1 1 1.04-1.08l5.5 5.25a.75.75 0 0 1 0 1.08l-5.5 5.25a.75.75 0 1 1-1.04-1.08l4.158-3.96H3.75A.75.75 0 0 1 3 10Z" clip-rule="evenodd" /></svg>';
@endphp

<div class="space-y-3">
    <div class="flex items-center gap-2 text-sm">
        @if ($chain['custom'])
            <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300">Changed for this employee</span>
        @else
            <span class="inline-flex items-center rounded-md bg-gray-50 px-2 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-inset ring-gray-500/20 dark:bg-white/5 dark:text-gray-300">Default: chain of command</span>
        @endif
        <span class="text-gray-500 dark:text-gray-400">Each step must approve before the next one sees the request.</span>
    </div>

    <ol class="flex flex-wrap items-stretch gap-y-3">
        <li class="flex items-center">
            <div class="flex h-full flex-col justify-center rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
                <span class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Request from</span>
                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $chain['employee'] }}</span>
            </div>
        </li>

        @forelse ($chain['steps'] as $index => $step)
            <li class="flex items-center">
                {!! $arrow !!}
                <div @class([
                    'flex h-full w-56 flex-col gap-1 rounded-xl border bg-white px-4 py-3 shadow-sm dark:bg-gray-900',
                    'border-gray-200 dark:border-white/10' => ! $step['missing'],
                    'border-danger-300 dark:border-danger-500/50' => $step['missing'],
                ])>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Step {{ $index + 1 }}</span>
                        <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $typeClasses[$step['type']] ?? '' }}">{{ $typeLabels[$step['type']] ?? $step['type'] }}</span>
                    </div>
                    <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $step['title'] }}</span>
                    @if ($step['unit'])
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $step['unit'] }}</span>
                    @endif
                    @if ($step['missing'])
                        <span class="text-xs font-medium text-danger-600 dark:text-danger-400">Nobody can approve this step right now; it is skipped.</span>
                    @elseif ($step['type'] !== 'role' && $step['people'] !== [])
                        <span class="text-xs text-gray-700 dark:text-gray-300">{{ $step['type'] !== 'employee' ? 'Now: ' : 'Covered by: ' }}{{ implode(', ', $step['people']) }}</span>
                    @endif
                </div>
            </li>
        @empty
            <li class="flex items-center">
                {!! $arrow !!}
                <div class="flex h-full w-56 flex-col justify-center rounded-xl border border-dashed border-gray-300 px-4 py-3 text-sm text-gray-500 dark:border-white/20 dark:text-gray-400">
                    No managers in the chain.
                </div>
            </li>
        @endforelse

        @if ($chain['finals'] !== [])
            <li class="flex items-center">
                {!! $arrow !!}
                <div class="flex h-full w-72 flex-col gap-2 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
                    <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Then, by leave type</span>
                    @foreach ($chain['finals'] as $final)
                        <div @class([
                            'flex flex-col gap-0.5 rounded-lg border bg-white px-3 py-2 dark:bg-gray-900',
                            'border-gray-200 dark:border-white/10' => ! $final['missing'],
                            'border-danger-300 dark:border-danger-500/50' => $final['missing'],
                        ])>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $final['title'] }}</span>
                                @isset ($typeLabels[$final['kind']])
                                    <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $typeClasses[$final['kind']] }}">{{ $typeLabels[$final['kind']] }}</span>
                                @endisset
                            </div>
                            @if ($final['unit'])
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $final['unit'] }}</span>
                            @endif
                            @if ($final['missing'])
                                <span class="text-xs font-medium text-danger-600 dark:text-danger-400">Nobody can approve this right now; it goes to the fallback approver.</span>
                            @elseif ($final['kind'] === 'position' && $final['people'] !== [])
                                <span class="text-xs text-gray-700 dark:text-gray-300">Now: {{ implode(', ', $final['people']) }}</span>
                            @endif
                            <div class="mt-1 flex flex-wrap gap-1">
                                @foreach ($final['types'] as $type)
                                    <span class="inline-flex items-center rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $type }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </li>
        @endif

        <li class="flex items-center">
            {!! $arrow !!}
            <div class="flex items-center rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm font-semibold text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-300">Approved</div>
        </li>
    </ol>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        @if ($chain['fallback'])
            If nobody can give the top approval (for example the head's post is vacant and nobody is acting), the request goes to <span class="font-medium text-gray-700 dark:text-gray-300">{{ $chain['fallback'] }}</span>. It is never approved just because nobody was there to decide it.
        @else
            If nobody can give the top approval, the request waits for a super admin. Set a fallback approver under Leave Approvals settings.
        @endif
    </p>
</div>
