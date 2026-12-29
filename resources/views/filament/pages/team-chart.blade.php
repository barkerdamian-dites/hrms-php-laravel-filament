<x-filament-panels::page>
    <div
        x-data="{
            zoom: $persist(1).as('team-chart-zoom'),
            query: '',
            collapsed: {},
            dragging: null,
            dropTarget: null,
            isMatch(name) {
                const query = this.query.trim().toLowerCase();
                return query !== '' && (name ?? '').toLowerCase().includes(query);
            },
            toggle(id) { this.collapsed[id] = ! this.collapsed[id] },
            setAll(state) {
                this.$root.querySelectorAll('[data-has-team]').forEach((el) => this.collapsed[el.dataset.employeeId] = state)
            },
            startDrag(event, employeeId) {
                this.dragging = employeeId;
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', employeeId);
            },
            endDrag() { this.dragging = null; this.dropTarget = null },
            drop(managerId) {
                const employeeId = this.dragging;
                this.endDrag();
                if (employeeId && String(employeeId) !== String(managerId)) {
                    this.$wire.mountAction('changeManager', { employee: employeeId, manager: managerId });
                }
            },
        }"
        class="org-chart space-y-4"
    >
        {{-- Toolbar --}}
        <div class="flex flex-col gap-3 rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 lg:flex-row lg:items-center lg:justify-between dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-gray-600 dark:text-gray-300">
                <span><strong class="text-gray-950 dark:text-white">{{ $totals['employees'] }}</strong> {{ str('employee')->plural($totals['employees']) }}</span>
                <span><strong class="text-gray-950 dark:text-white">{{ $totals['managers'] }}</strong> {{ str('manager')->plural($totals['managers']) }}</span>
                @if ($totals['acting'])
                    <span><strong class="text-info-600 dark:text-info-400">{{ $totals['acting'] }}</strong> acting</span>
                @endif
                @if ($totals['suspended'])
                    <span><strong class="text-warning-600 dark:text-warning-400">{{ $totals['suspended'] }}</strong> suspended</span>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="w-56">
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                        <x-filament::input type="search" x-model="query" placeholder="Find an employee or position" />
                    </x-filament::input.wrapper>
                </div>

                <x-filament::button color="gray" size="sm" icon="heroicon-m-arrows-pointing-out" x-on:click="setAll(false)">Expand all</x-filament::button>
                <x-filament::button color="gray" size="sm" icon="heroicon-m-arrows-pointing-in" x-on:click="setAll(true)">Collapse all</x-filament::button>

                <div class="flex items-center rounded-lg ring-1 ring-gray-950/10 dark:ring-white/20">
                    <x-filament::icon-button icon="heroicon-m-minus" color="gray" label="Zoom out" x-on:click="zoom = Math.max(0.4, +(zoom - 0.1).toFixed(1))" />
                    <button type="button" class="w-12 text-center text-xs tabular-nums text-gray-600 dark:text-gray-300" x-on:click="zoom = 1" x-text="Math.round(zoom * 100) + '%'" title="Reset zoom"></button>
                    <x-filament::icon-button icon="heroicon-m-plus" color="gray" label="Zoom in" x-on:click="zoom = Math.min(1.5, +(zoom + 0.1).toFixed(1))" />
                </div>
            </div>
        </div>

        {{-- Jump between the whole ministry, its own office (staff not in a department) and its departments --}}
        @if ($departments->isNotEmpty() || $officeCount > 0)
            @php
                $pill = 'rounded-full px-3 py-1 text-xs font-medium ring-1 transition';
                $idle = 'bg-white text-gray-700 ring-gray-950/10 hover:bg-primary-50 hover:text-primary-700 hover:ring-primary-400 dark:bg-gray-900 dark:text-gray-200 dark:ring-white/10 dark:hover:bg-primary-500/10';
                $current = 'bg-primary-600 text-white ring-primary-600';
            @endphp
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-gray-500 dark:text-gray-400">Show:</span>
                <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['ministry' => $place->id]) }}" wire:navigate class="{{ $pill }} {{ $office ? $idle : $current }}">Whole {{ $place->is_governor_office ? 'office' : 'ministry' }}</a>
                @if ($officeCount > 0)
                    <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['ministry' => $place->id, 'office' => 1]) }}" wire:navigate class="{{ $pill }} {{ $office ? $current : $idle }}">
                        {{ $place->is_governor_office ? 'Governor\'s Office staff' : 'Ministry office' }} <span @class(['text-gray-400' => ! $office, 'text-primary-100' => $office])>· {{ $officeCount }}</span>
                    </a>
                @endif
                @foreach ($departments as $dept)
                    <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['department' => $dept->id]) }}" wire:navigate class="{{ $pill }} {{ $idle }}">
                        {{ $dept->displayName() }} <span class="text-gray-400">· {{ $dept->employers_count }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        @if ($units->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-gray-500 dark:text-gray-400">Show:</span>
                <span class="rounded-full bg-primary-600 px-3 py-1 text-xs font-medium text-white ring-1 ring-primary-600">Whole department</span>
                @foreach ($units as $departmentUnit)
                    <a href="{{ \App\Filament\Pages\TeamChart::getUrl(['unit' => $departmentUnit->id]) }}" wire:navigate class="rounded-full bg-white px-3 py-1 text-xs font-medium text-gray-700 ring-1 ring-gray-950/10 transition hover:bg-primary-50 hover:text-primary-700 hover:ring-primary-400 dark:bg-gray-900 dark:text-gray-200 dark:ring-white/10 dark:hover:bg-primary-500/10">
                        {{ $departmentUnit->displayName() }} <span class="text-gray-400">· {{ $departmentUnit->employers_count }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        {{-- Canvas --}}
        <div
            x-init="$nextTick(() => $el.scrollLeft = ($el.scrollWidth - $el.clientWidth) / 2)"
            class="org-canvas max-h-[75vh] overflow-auto rounded-xl bg-gray-50 p-8 ring-1 ring-gray-950/5 dark:bg-gray-950 dark:ring-white/10"
        >
            @if ($roots->isEmpty())
                <div class="py-12 text-center text-sm text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-user-group" class="mx-auto mb-2 size-8 text-gray-400" />
                    No employees in this {{ $isUnit ? 'unit' : ($isDepartment ? 'department' : 'ministry') }} yet.
                </div>
            @else
                <div class="org-zoom mx-auto w-max" x-bind:style="{ zoom: zoom }">
                    <ul class="org-tree">
                        <li>
                            {{-- The unit itself is the root; dropping here removes the manager --}}
                            <div
                                @if ($canChangeManager)
                                    x-on:dragover.prevent="if (dragging) { dropTarget = 'none'; $event.dataTransfer.dropEffect = 'move' }"
                                    x-on:dragleave="if (! $el.contains($event.relatedTarget)) dropTarget = null"
                                    x-on:drop.prevent="drop(null)"
                                @endif
                                x-bind:class="{ 'org-drop': dropTarget === 'none' }"
                                class="org-node w-80 rounded-2xl bg-gradient-to-b from-primary-50 to-white p-4 text-center shadow-md ring-2 ring-primary-400/60 dark:from-primary-500/10 dark:to-gray-900 dark:ring-primary-400/40"
                            >
                                <div class="mx-auto mb-2 flex size-9 items-center justify-center rounded-full bg-primary-500/15 text-primary-600 dark:text-primary-400">
                                    <x-filament::icon :icon="$isUnit ? 'heroicon-m-rectangle-stack' : ($isDepartment ? 'heroicon-m-rectangle-group' : ($place->is_governor_office ? 'heroicon-m-star' : 'heroicon-m-building-library'))" class="size-5" />
                                </div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-primary-700 dark:text-primary-400">{{ $isUnit ? 'Unit' : ($isDepartment ? 'Department' : ($place->is_governor_office ? 'Governor\'s Office' : 'Ministry')) }}</p>
                                <h2 class="mt-1 font-semibold text-gray-950 dark:text-white">{{ $place->displayName() }}</h2>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" x-show="! dragging">{{ $roots->count() }} at the top of the reporting line</p>
                                <p class="mt-1 text-xs font-medium text-primary-600 dark:text-primary-400" x-show="dragging" x-cloak>Drop here to remove their manager</p>
                            </div>

                            <ul>
                                @foreach ($roots as $employee)
                                    <li wire:key="employee-{{ $employee->id }}">
                                        @include('filament.pages.team-chart.employee-node', ['employee' => $employee])
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    </ul>
                </div>
            @endif
        </div>

        <p class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
            <x-filament::icon icon="heroicon-m-information-circle" class="size-4" />
            Click a person to open their record.
            @if ($canChangeManager)
                Drag a person onto someone else to change who they report to; their team moves with them.
            @endif
            People whose manager works elsewhere appear at the top.
        </p>
    </div>

    @include('filament.pages.partials.org-tree-styles')
</x-filament-panels::page>
