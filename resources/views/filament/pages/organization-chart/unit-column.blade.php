{{--
    One column of the chart: a ministry (or the Governor's Office's own departments)
    with its departments stacked underneath. The whole column is a drop target.
--}}
<div
    data-unit-id="{{ $unit->id }}"
    class="flex w-72 flex-col transition"
    x-on:dragover.prevent="if (dragging) { dropTarget = {{ $unit->id }}; $event.dataTransfer.dropEffect = 'move' }"
    x-on:dragleave="if (! $el.contains($event.relatedTarget)) dropTarget = null"
    x-on:drop.prevent="drop({{ $unit->id }})"
    x-bind:class="{ 'org-drop': dropTarget === {{ $unit->id }} && dragFrom !== {{ $unit->id }} }"
>
    {{-- Unit header card --}}
    <div
        data-name="{{ $heading }}"
        x-bind:class="{ 'org-match': isMatch($el.dataset.name) }"
        @class([
            'org-node group relative rounded-xl p-4 shadow-sm ring-1 transition hover:shadow-md',
            'bg-amber-50/70 ring-amber-300 border-2 border-dashed border-amber-300/70 dark:bg-amber-500/5 dark:ring-amber-400/30' => $isGovernorOffice,
            'bg-white ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10' => ! $isGovernorOffice,
        ])
    >
        <div class="flex items-start gap-3">
            <div @class([
                'flex size-9 shrink-0 items-center justify-center rounded-lg',
                'bg-amber-400/20 text-amber-600 dark:text-amber-400' => $isGovernorOffice,
                'bg-primary-500/10 text-primary-600 dark:text-primary-400' => ! $isGovernorOffice,
            ])>
                <x-filament::icon :icon="$isGovernorOffice ? 'heroicon-m-star' : 'heroicon-m-building-library'" class="size-5" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $isGovernorOffice ? 'Governor\'s Office' : 'Ministry' }}</p>
                <h3 class="font-semibold leading-snug text-gray-950 [overflow-wrap:anywhere] dark:text-white">
                    <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['ministry' => $unit->id]) }}" class="hover:text-primary-600 hover:underline dark:hover:text-primary-400" title="Show the employee chart">{{ $heading }}</a>
                </h3>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ $subheading ?? $unit->departments->count().' '.str('department')->plural($unit->departments->count()).' · '.$unit->employers_count.' '.str('employee')->plural($unit->employers_count) }}
                </p>
            </div>
        </div>

        <div class="mt-3 flex items-center justify-between border-t border-gray-950/5 pt-2 dark:border-white/5">
            <button type="button" x-on:click="toggle('{{ $unit->id }}')" class="flex items-center gap-1 text-xs font-medium text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200">
                <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 transition" x-bind:class="{ '-rotate-90': collapsed['{{ $unit->id }}'] }" />
                <span x-text="collapsed['{{ $unit->id }}'] ? 'Show departments' : 'Hide departments'">Hide departments</span>
            </button>

            <div class="flex gap-0.5 opacity-60 transition group-hover:opacity-100">
                <x-filament::icon-button icon="heroicon-m-user-group" color="gray" size="sm" label="Employee chart" tooltip="Employee chart"
                    :href="\App\Filament\Pages\TeamChart::getUrl(['ministry' => $unit->id])" tag="a" />
                @if ($can['createDepartment'])
                    <x-filament::icon-button icon="heroicon-m-plus" color="primary" size="sm" label="Add department" tooltip="Add department"
                        wire:click="mountAction('createDepartment', { ministry: {{ $unit->id }} })" />
                @endif
                @if (! $isGovernorOffice && $can['updateMinistry'])
                    <x-filament::icon-button icon="heroicon-m-pencil-square" color="gray" size="sm" label="Edit ministry" tooltip="Edit"
                        wire:click="mountAction('editMinistry', { ministry: {{ $unit->id }} })" />
                @endif
                @if (! $isGovernorOffice && $can['deleteMinistry'])
                    @php($deletable = $unit->departments->isEmpty() && $unit->employers_count === 0)
                    <x-filament::icon-button icon="heroicon-m-trash" color="danger" size="sm" label="Delete ministry"
                        :tooltip="$deletable ? 'Delete' : 'Move its departments and employees before deleting'"
                        :disabled="! $deletable"
                        wire:click="mountAction('deleteMinistry', { ministry: {{ $unit->id }} })" />
                @endif
            </div>
        </div>
    </div>

    {{-- Departments --}}
    <div x-show="! collapsed['{{ $unit->id }}']" x-collapse class="pt-4">
        <div class="org-stack space-y-2">
            {{-- Staff who sit directly under the ministry, not in a department (e.g. Permanent Secretary, Minister) --}}
            @if (($ministryLevel ?? collect())->isNotEmpty())
                <div
                    data-name="{{ $isGovernorOffice ? 'Governor\'s Office staff' : 'Ministry office' }}"
                    x-bind:class="{ 'org-match': isMatch($el.dataset.name) }"
                    class="org-dept org-node rounded-lg bg-primary-50/60 px-3 py-2 ring-1 ring-primary-200 dark:bg-primary-500/5 dark:ring-primary-400/20"
                >
                    <div class="flex items-center gap-2">
                        <x-filament::icon icon="heroicon-m-user-circle" class="size-4 shrink-0 text-primary-500" />
                        <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['ministry' => $unit->id, 'office' => 1]) }}" class="min-w-0 flex-1 text-sm font-medium leading-snug text-gray-900 hover:text-primary-600 hover:underline dark:text-gray-100 dark:hover:text-primary-400" title="Show the employee chart">
                            {{ $isGovernorOffice ? 'Governor\'s Office staff' : 'Ministry office' }}
                        </a>
                        <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ $ministryLevel->count() }}</span>
                    </div>
                    <div class="mt-1 space-y-0.5 pl-6">
                        @foreach ($ministryLevel->take(4) as $person)
                            <p class="text-xs leading-snug text-gray-600 [overflow-wrap:anywhere] dark:text-gray-300">
                                <span class="font-medium text-gray-800 dark:text-gray-200">{{ $person->getTranslation('full_name', 'en') }}</span>@if ($person->position) · {{ $person->position->getTranslation('name', 'en') }}@endif
                            </p>
                        @endforeach
                        @if ($ministryLevel->count() > 4)
                            <p class="text-xs text-gray-500 dark:text-gray-400">and {{ $ministryLevel->count() - 4 }} more</p>
                        @endif
                    </div>
                </div>
            @endif

            @forelse ($unit->departments as $department)
                <div
                    wire:key="department-{{ $department->id }}"
                    data-name="{{ $department->displayName() }}"
                    @if ($can['updateDepartment'])
                        draggable="true"
                        x-on:dragstart="startDrag($event, {{ $department->id }}, {{ $unit->id }})"
                        x-on:dragend="endDrag()"
                    @endif
                    x-bind:class="{ 'org-match': isMatch($el.dataset.name), 'opacity-40': dragging === {{ $department->id }} }"
                    class="org-dept org-node rounded-lg bg-white px-3 py-2 shadow-xs ring-1 ring-gray-950/10 transition hover:ring-primary-400 dark:bg-gray-900 dark:ring-white/10 {{ $can['updateDepartment'] ? 'cursor-grab active:cursor-grabbing' : '' }}"
                >
                    <div class="group flex items-center gap-2">
                    @if ($can['updateDepartment'])
                        <x-filament::icon icon="heroicon-m-bars-2" class="size-4 shrink-0 text-gray-300 dark:text-gray-600" />
                    @endif
                    <div class="min-w-0 flex-1">
                        <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['department' => $department->id]) }}" draggable="false" class="block text-sm font-medium leading-snug text-gray-900 [overflow-wrap:anywhere] hover:text-primary-600 hover:underline dark:text-gray-100 dark:hover:text-primary-400" title="Show the employee chart">{{ $department->displayName() }}</a>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $department->employers_count }} {{ str('employee')->plural($department->employers_count) }}{{ ($head = $departmentHeads->get($department->id)) ? ' · Head: '.$head->getTranslation('full_name', 'en') : '' }}</p>
                    </div>
                    <div class="flex shrink-0 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
                        @if ($can['createUnit'])
                            <x-filament::icon-button icon="heroicon-m-plus" color="primary" size="xs" label="Add unit" tooltip="Add unit"
                                wire:click="mountAction('createUnit', { department: {{ $department->id }} })" />
                        @endif
                        @if ($can['updateDepartment'])
                            <x-filament::icon-button icon="heroicon-m-pencil-square" color="gray" size="xs" label="Edit department" tooltip="Edit or move"
                                wire:click="mountAction('editDepartment', { department: {{ $department->id }} })" />
                        @endif
                        @if ($can['deleteDepartment'])
                            <x-filament::icon-button icon="heroicon-m-trash" color="danger" size="xs" label="Delete department"
                                :tooltip="$department->employers_count > 0 || $department->units->isNotEmpty() ? 'Move its units and employees before deleting' : 'Delete'"
                                :disabled="$department->employers_count > 0 || $department->units->isNotEmpty()"
                                wire:click="mountAction('deleteDepartment', { department: {{ $department->id }} })" />
                        @endif
                    </div>
                    </div>

                    {{-- Units inside the department --}}
                    @if ($department->units->isNotEmpty())
                        <div class="mt-2 space-y-1 border-l-2 border-gray-200 pl-2 dark:border-white/10">
                            @foreach ($department->units as $departmentUnit)
                                <div
                                    wire:key="department-unit-{{ $departmentUnit->id }}"
                                    data-name="{{ $departmentUnit->displayName() }}"
                                    x-bind:class="{ 'org-match': isMatch($el.dataset.name) }"
                                    class="group flex items-center gap-1 rounded-md bg-gray-50 px-2 py-1 dark:bg-white/5"
                                >
                                    <div class="min-w-0 flex-1">
                                        <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['unit' => $departmentUnit->id]) }}" draggable="false" class="block text-xs font-medium leading-snug text-gray-800 [overflow-wrap:anywhere] hover:text-primary-600 hover:underline dark:text-gray-200 dark:hover:text-primary-400" title="Show the employee chart">{{ $departmentUnit->displayName() }}</a>
                                        <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $departmentUnit->employers_count }} {{ str('employee')->plural($departmentUnit->employers_count) }} · {{ $departmentUnit->head ? 'Head: '.$departmentUnit->head->getTranslation('full_name', 'en') : 'No head' }}</p>
                                    </div>
                                    <div class="flex shrink-0 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
                                        @if ($can['updateUnit'])
                                            <x-filament::icon-button icon="heroicon-m-pencil-square" color="gray" size="xs" label="Edit unit" tooltip="Edit or move"
                                                wire:click="mountAction('editUnit', { unit: {{ $departmentUnit->id }} })" />
                                        @endif
                                        @if ($can['deleteUnit'])
                                            <x-filament::icon-button icon="heroicon-m-trash" color="danger" size="xs" label="Delete unit"
                                                :tooltip="$departmentUnit->employers_count > 0 ? 'Move its employees before deleting' : 'Delete'"
                                                :disabled="$departmentUnit->employers_count > 0"
                                                wire:click="mountAction('deleteUnit', { unit: {{ $departmentUnit->id }} })" />
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <div class="org-dept rounded-lg border border-dashed border-gray-300 px-3 py-3 text-center text-xs text-gray-400 dark:border-white/15">
                    No departments yet
                </div>
            @endforelse

            @if ($can['createDepartment'])
                <button
                    type="button"
                    wire:click="mountAction('createDepartment', { ministry: {{ $unit->id }} })"
                    class="org-dept flex w-full items-center justify-center gap-1 rounded-lg border border-dashed border-gray-300 px-3 py-2 text-xs font-medium text-gray-500 transition hover:border-primary-400 hover:bg-primary-50 hover:text-primary-600 dark:border-white/15 dark:text-gray-400 dark:hover:bg-primary-500/10"
                >
                    <x-filament::icon icon="heroicon-m-plus" class="size-4" />
                    Add department
                </button>
            @endif
        </div>
    </div>
</div>
