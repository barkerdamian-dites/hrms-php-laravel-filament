<x-filament-panels::page>
    <div
        x-data="{
            zoom: $persist(1).as('org-chart-zoom'),
            query: '',
            collapsed: $persist({}).as('org-chart-collapsed'),
            dragging: null,
            dragFrom: null,
            dropTarget: null,
            isMatch(name) {
                const query = this.query.trim().toLowerCase();
                return query !== '' && (name ?? '').toLowerCase().includes(query);
            },
            toggle(id) { this.collapsed[id] = ! this.collapsed[id] },
            setAll(state) {
                this.$root.querySelectorAll('[data-unit-id]').forEach((el) => this.collapsed[el.dataset.unitId] = state)
            },
            startDrag(event, departmentId, unitId) {
                this.dragging = departmentId;
                this.dragFrom = unitId;
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', departmentId);
            },
            endDrag() { this.dragging = null; this.dragFrom = null; this.dropTarget = null },
            drop(unitId) {
                const departmentId = this.dragging;
                const from = this.dragFrom;
                this.endDrag();
                if (departmentId && String(unitId) !== String(from)) {
                    this.$wire.mountAction('moveDepartment', { department: departmentId, ministry: unitId });
                }
            },
        }"
        class="org-chart space-y-4"
    >
        {{-- Toolbar --}}
        <div class="flex flex-col gap-3 rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 lg:flex-row lg:items-center lg:justify-between dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-gray-600 dark:text-gray-300">
                <span><strong class="text-gray-950 dark:text-white">{{ $totals['ministries'] }}</strong> {{ str('ministry')->plural($totals['ministries']) }}</span>
                <span><strong class="text-gray-950 dark:text-white">{{ $totals['departments'] }}</strong> {{ str('department')->plural($totals['departments']) }}</span>
                <span><strong class="text-gray-950 dark:text-white">{{ $totals['employees'] }}</strong> {{ str('employee')->plural($totals['employees']) }}</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="w-56">
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                        <x-filament::input type="search" x-model="query" placeholder="Find a ministry or department" />
                    </x-filament::input.wrapper>
                </div>

                <x-filament::button color="gray" size="sm" icon="heroicon-m-arrows-pointing-out" x-on:click="setAll(false)">Expand all</x-filament::button>
                <x-filament::button color="gray" size="sm" icon="heroicon-m-arrows-pointing-in" x-on:click="setAll(true)">Collapse all</x-filament::button>

                <div class="flex items-center rounded-lg ring-1 ring-gray-950/10 dark:ring-white/20">
                    <x-filament::icon-button icon="heroicon-m-minus" color="gray" label="Zoom out" x-on:click="zoom = Math.max(0.5, +(zoom - 0.1).toFixed(1))" />
                    <button type="button" class="w-12 text-center text-xs tabular-nums text-gray-600 dark:text-gray-300" x-on:click="zoom = 1" x-text="Math.round(zoom * 100) + '%'" title="Reset zoom"></button>
                    <x-filament::icon-button icon="heroicon-m-plus" color="gray" label="Zoom in" x-on:click="zoom = Math.min(1.5, +(zoom + 0.1).toFixed(1))" />
                </div>

                @if ($can['createMinistry'])
                    {{ $this->createMinistryAction }}
                @endif
            </div>
        </div>

        {{-- Canvas --}}
        <div
            x-ref="canvas"
            x-init="$nextTick(() => $el.scrollLeft = ($el.scrollWidth - $el.clientWidth) / 2)"
            class="org-canvas max-h-[75vh] overflow-auto rounded-xl bg-gray-50 p-8 ring-1 ring-gray-950/5 dark:bg-gray-950 dark:ring-white/10">
            @if (! $governorOffice)
                <p class="text-center text-sm text-gray-500">The Governor's Office record is missing. Run the database migrations.</p>
            @else
                <div class="org-zoom mx-auto w-max" x-bind:style="{ zoom: zoom }">
                    <ul class="org-tree">
                        <li>
                            {{-- Governor's Office --}}
                            <div
                                wire:key="unit-card-{{ $governorOffice->id }}"
                                data-name="{{ $governorOffice->displayName() }}"
                                x-bind:class="{ 'org-match': isMatch($el.dataset.name) }"
                                class="org-node org-root group relative w-80 rounded-2xl bg-gradient-to-b from-amber-50 to-white p-5 text-center shadow-md ring-2 ring-amber-400/70 dark:from-amber-500/10 dark:to-gray-900 dark:ring-amber-400/50"
                            >
                                <div class="mx-auto mb-2 flex size-10 items-center justify-center rounded-full bg-amber-400/20 text-amber-600 dark:text-amber-400">
                                    <x-filament::icon icon="heroicon-s-star" class="size-5" />
                                </div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-700 dark:text-amber-400">Head of Government</p>
                                <h2 class="mt-1 text-lg font-semibold text-gray-950 dark:text-white">{{ $governorOffice->displayName() }}</h2>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $totals['ministries'] }} {{ str('ministry')->plural($totals['ministries']) }} ·
                                    {{ $governorOffice->employers_count }} direct {{ str('employee')->plural($governorOffice->employers_count) }}
                                </p>

                                <div class="mt-3 flex justify-center gap-1">
                                    @if ($can['updateMinistry'])
                                        <x-filament::icon-button icon="heroicon-m-pencil-square" color="gray" size="sm" label="Edit Governor's Office" tooltip="Edit"
                                            wire:click="mountAction('editMinistry', { ministry: {{ $governorOffice->id }} })" />
                                    @endif
                                    @if ($can['createMinistry'])
                                        <x-filament::icon-button icon="heroicon-m-building-library" color="primary" size="sm" label="Add ministry" tooltip="Add ministry"
                                            wire:click="mountAction('createMinistry')" />
                                    @endif
                                </div>
                            </div>

                            <ul>
                                {{-- The Governor's Office's own departments --}}
                                <li>
                                    @include('filament.pages.organization-chart.unit-column', [
                                        'unit' => $governorOffice,
                                        'heading' => 'Office of the Governor',
                                        'subheading' => 'Departments reporting directly to the Governor',
                                        'isGovernorOffice' => true,
                                    ])
                                </li>

                                @foreach ($ministries as $ministry)
                                    <li wire:key="ministry-{{ $ministry->id }}">
                                        @include('filament.pages.organization-chart.unit-column', [
                                            'unit' => $ministry,
                                            'heading' => $ministry->displayName(),
                                            'subheading' => null,
                                            'isGovernorOffice' => false,
                                        ])
                                    </li>
                                @endforeach

                                @if ($can['createMinistry'])
                                    <li>
                                        <button
                                            type="button"
                                            wire:click="mountAction('createMinistry')"
                                            class="flex h-28 w-60 flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-gray-300 text-sm font-medium text-gray-500 transition hover:border-primary-400 hover:bg-primary-50 hover:text-primary-600 dark:border-white/15 dark:text-gray-400 dark:hover:bg-primary-500/10"
                                        >
                                            <x-filament::icon icon="heroicon-m-plus-circle" class="size-6" />
                                            Add ministry
                                        </button>
                                    </li>
                                @endif
                            </ul>
                        </li>
                    </ul>
                </div>
            @endif
        </div>

        <p class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
            <x-filament::icon icon="heroicon-m-information-circle" class="size-4" />
            Hover a box to edit, add or delete. Drag a department onto another column to move it, along with its employees.
        </p>
    </div>

    <style>
        .org-chart { --org-line: rgb(209 213 219); }
        .dark .org-chart { --org-line: rgb(255 255 255 / 0.15); }

        .org-tree, .org-tree ul { list-style: none; margin: 0; padding: 0; display: flex; justify-content: center; }
        .org-tree ul { position: relative; padding-top: 28px; align-items: flex-start; }
        .org-tree li { position: relative; display: flex; flex-direction: column; align-items: center; padding: 28px 10px 0; }
        .org-tree > li { padding-top: 0; }

        /* Horizontal bar + drop to each child */
        .org-tree ul > li::before,
        .org-tree ul > li::after { content: ''; position: absolute; top: 0; width: 50%; height: 28px; border-top: 2px solid var(--org-line); }
        .org-tree ul > li::before { right: 50%; }
        .org-tree ul > li::after { left: 50%; border-left: 2px solid var(--org-line); }
        .org-tree ul > li:first-child::before,
        .org-tree ul > li:last-child::after { border-top: 0; }
        .org-tree ul > li:last-child::before { border-right: 2px solid var(--org-line); border-top-right-radius: 10px; }
        .org-tree ul > li:first-child::after { border-top-left-radius: 10px; }
        .org-tree ul > li:only-child::before { display: none; }
        .org-tree ul > li:only-child::after { border-top: 0; border-radius: 0; }

        /* Line down from a parent to its children's bar */
        .org-tree ul::before { content: ''; position: absolute; top: 0; left: 50%; height: 28px; border-left: 2px solid var(--org-line); }

        /* Departments hang from their ministry in a vertical stack */
        .org-stack { position: relative; margin-left: 18px; padding-left: 18px; border-left: 2px solid var(--org-line); }
        .org-stack > .org-dept { position: relative; }
        .org-stack > .org-dept::before { content: ''; position: absolute; left: -18px; top: 50%; width: 16px; border-top: 2px solid var(--org-line); }
        .org-stack > :last-child::after { content: ''; position: absolute; left: -20px; top: calc(50% + 1px); bottom: -2px; border-left: 4px solid rgb(249 250 251); }
        .dark .org-stack > :last-child::after { border-left-color: rgb(3 7 18); }

        .org-match { outline: 3px solid rgb(250 204 21); outline-offset: 3px; }
        .org-drop { outline: 2px dashed var(--color-primary-500, #3b82f6); outline-offset: 6px; border-radius: 1rem; }
    </style>
</x-filament-panels::page>
