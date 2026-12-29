{{-- One person on the team chart, followed recursively by the people who report to them. --}}
@php
    $team = $childrenByManager->get($employee->id, collect());
    $name = $employee->getTranslation('full_name', 'en');
    $position = $employee->position?->getTranslation('name', 'en');
    $acting = \App\Filament\Pages\TeamChart::actingLabel($employee);
    $status = $employee->employmentStatus?->code;
    $pending = $pendingActions->get($employee->id);
    $initials = collect(explode(' ', $name))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('');
@endphp

<div
    data-employee-id="{{ $employee->id }}"
    @if ($team->isNotEmpty()) data-has-team @endif
    data-name="{{ $name }} {{ $position }}"
    @if ($canChangeManager)
        draggable="true"
        x-on:dragstart.stop="startDrag($event, {{ $employee->id }})"
        x-on:dragend="endDrag()"
        x-on:dragover.prevent.stop="if (dragging && dragging !== {{ $employee->id }}) { dropTarget = {{ $employee->id }}; $event.dataTransfer.dropEffect = 'move' }"
        x-on:dragleave="if (! $el.contains($event.relatedTarget)) dropTarget = null"
        x-on:drop.prevent.stop="drop({{ $employee->id }})"
    @endif
    x-bind:class="{
        'org-match': isMatch($el.dataset.name),
        'org-drop': dropTarget === {{ $employee->id }},
        'opacity-40': dragging === {{ $employee->id }},
    }"
    @class([
        'org-node group relative w-60 rounded-xl bg-white p-3 text-start shadow-sm ring-1 transition hover:shadow-md dark:bg-gray-900',
        'ring-gray-950/10 dark:ring-white/10' => ! $acting && $status !== 'suspended',
        'ring-2 ring-info-400 dark:ring-info-500/60' => $acting,
        'ring-2 ring-warning-400 dark:ring-warning-500/60' => $status === 'suspended',
        'cursor-grab active:cursor-grabbing' => $canChangeManager,
    ])
>
    <a href="{{ $this->employeeUrl($employee) }}" draggable="false" class="flex items-start gap-3">
        <span @class([
            'flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
            'bg-primary-500/10 text-primary-700 dark:text-primary-300' => $team->isNotEmpty(),
            'bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-300' => $team->isEmpty(),
        ])>{{ $initials }}</span>
        <span class="min-w-0 flex-1">
            <span class="block font-semibold leading-snug text-gray-950 [overflow-wrap:anywhere] group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">{{ $name }}</span>
            <span class="block text-xs leading-snug text-gray-600 dark:text-gray-300">{{ $position ?? 'No position' }}</span>
            @if ($isDepartment)
                @if ($employee->unit)
                    <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ $employee->unit->displayName() }}</span>
                @endif
            @elseif (! $isUnit)
                <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ $employee->department ? $employee->workplace() : ($employee->ministry?->is_governor_office ? 'Governor\'s Office' : 'Ministry office') }}</span>
            @endif
        </span>
    </a>

    @if ($acting || in_array($status, ['suspended', 'probation', 'future_hired'], true) || $pending)
        <div class="mt-2 flex flex-wrap gap-1">
            @if ($acting)
                <x-filament::badge color="info" size="sm" icon="heroicon-m-arrow-path-rounded-square">{{ $acting }}</x-filament::badge>
            @endif
            @if ($status === 'suspended')
                <x-filament::badge color="warning" size="sm" icon="heroicon-m-pause-circle">Suspended</x-filament::badge>
            @elseif ($status === 'probation')
                <x-filament::badge color="gray" size="sm">Probation</x-filament::badge>
            @elseif ($status === 'future_hired')
                <x-filament::badge color="gray" size="sm">Starting soon</x-filament::badge>
            @endif
            @if ($pending)
                <x-filament::badge color="warning" size="sm" icon="heroicon-m-clock">{{ $pending->label() }} pending</x-filament::badge>
            @endif
        </div>
    @endif

    @if ($team->isNotEmpty())
        <button type="button" x-on:click="toggle({{ $employee->id }})"
            class="mt-2 flex w-full items-center justify-center gap-1 border-t border-gray-950/5 pt-1.5 text-xs font-medium text-gray-500 hover:text-gray-800 dark:border-white/5 dark:text-gray-400 dark:hover:text-gray-200">
            <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 transition" x-bind:class="{ '-rotate-90': collapsed[{{ $employee->id }}] }" />
            {{ $team->count() }} direct {{ str('report')->plural($team->count()) }}
        </button>
    @endif
</div>

@if ($team->isNotEmpty())
    <ul x-show="! collapsed[{{ $employee->id }}]">
        @foreach ($team as $member)
            <li wire:key="employee-{{ $member->id }}">
                @include('filament.pages.team-chart.employee-node', ['employee' => $member])
            </li>
        @endforeach
    </ul>
@endif
