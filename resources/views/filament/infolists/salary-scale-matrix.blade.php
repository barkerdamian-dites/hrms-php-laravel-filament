@php
    $livewire = $getLivewire();
    $canEdit = $livewire->canEditGrid();
    $rows = $livewire->rows;
    $stepCount = $livewire->stepCount;
@endphp

<div
    x-data="{
        move(event, row, column) {
            const next = this.$root.querySelector(`[data-cell='${row + 1}:${column}']`);

            if (next) {
                event.preventDefault();
                next.focus();
                next.select();
            }
        },
        paste(event, row, column) {
            const text = event.clipboardData.getData('text');

            if (! /[\t\n]/.test(text.trim())) {
                return;
            }

            event.preventDefault();
            $wire.pasteBlock(row, column, text);
        },
    }"
    class="space-y-3"
>
    @if ($canEdit)
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Click a cell to change it. You can paste a block copied from Excel into any cell, and press Enter to move down.
        </p>
    @endif

    <div class="overflow-x-auto rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="w-28 px-2 py-2 text-start font-semibold text-gray-950 dark:text-white">Grade</th>
                    @for ($column = 0; $column < $stepCount; $column++)
                        <th class="px-2 py-2 text-end font-semibold text-gray-950 dark:text-white">Step {{ $column + 1 }}</th>
                    @endfor
                    @if ($canEdit)
                        <th class="w-10"></th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                @forelse ($rows as $rowIndex => $row)
                    <tr wire:key="salary-grade-row-{{ $rowIndex }}">
                        <th class="p-1 text-start">
                            @if ($canEdit)
                                <input
                                    type="text"
                                    wire:model="rows.{{ $rowIndex }}.grade"
                                    data-cell="{{ $rowIndex }}:-1"
                                    x-on:keydown.enter="move($event, {{ $rowIndex }}, -1)"
                                    x-on:paste="paste($event, {{ $rowIndex }}, -1)"
                                    placeholder="Grade"
                                    @class([
                                        'w-full rounded-md border-0 bg-transparent px-2 py-1.5 font-semibold text-gray-950 ring-1 ring-inset focus:ring-2 focus:ring-primary-600 dark:text-white',
                                        'ring-danger-600' => $errors->has("rows.{$rowIndex}.grade"),
                                        'ring-gray-200 dark:ring-white/10' => ! $errors->has("rows.{$rowIndex}.grade"),
                                    ])
                                    @error("rows.{$rowIndex}.grade") title="{{ $message }}" @enderror
                                />
                            @else
                                <span class="px-2 font-semibold text-gray-950 dark:text-white">{{ $row['grade'] }}</span>
                            @endif
                        </th>
                        @for ($column = 0; $column < $stepCount; $column++)
                            <td class="p-1">
                                @if ($canEdit)
                                    <input
                                        type="text"
                                        inputmode="decimal"
                                        wire:model="rows.{{ $rowIndex }}.amounts.{{ $column }}"
                                        data-cell="{{ $rowIndex }}:{{ $column }}"
                                        x-on:keydown.enter="move($event, {{ $rowIndex }}, {{ $column }})"
                                        x-on:paste="paste($event, {{ $rowIndex }}, {{ $column }})"
                                        x-on:focus="$event.target.select()"
                                        @class([
                                            'w-full min-w-20 rounded-md border-0 bg-transparent px-2 py-1.5 text-end text-gray-700 ring-1 ring-inset focus:ring-2 focus:ring-primary-600 dark:text-gray-200',
                                            'ring-danger-600' => $errors->has("rows.{$rowIndex}.amounts.{$column}"),
                                            'ring-gray-200 dark:ring-white/10' => ! $errors->has("rows.{$rowIndex}.amounts.{$column}"),
                                        ])
                                        @error("rows.{$rowIndex}.amounts.{$column}") title="{{ $message }}" @enderror
                                    />
                                @else
                                    <span class="block px-2 text-end text-gray-700 dark:text-gray-300">
                                        {{ filled($row['amounts'][$column] ?? null) ? number_format((float) $row['amounts'][$column], 2) : '—' }}
                                    </span>
                                @endif
                            </td>
                        @endfor
                        @if ($canEdit)
                            <td class="p-1 text-center">
                                <x-filament::icon-button
                                    icon="heroicon-m-trash"
                                    color="gray"
                                    size="sm"
                                    label="Remove grade"
                                    wire:click="removeGrade({{ $rowIndex }})"
                                />
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $stepCount + 2 }}" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">
                            No grades yet. Add one, or paste a block copied from Excel into the first cell.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @error('rows')
        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
    @enderror

    @if ($errors->hasAny(['rows.*.grade', 'rows.*.amounts.*']))
        <p class="text-sm text-danger-600 dark:text-danger-400">Fix the cells outlined in red (hover over one to see why), then save again.</p>
    @endif

    @if ($canEdit)
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button wire:click="saveGrid" icon="heroicon-m-check">
                Save changes
            </x-filament::button>
            <x-filament::button wire:click="addGrade" color="gray" icon="heroicon-m-plus">
                Add grade
            </x-filament::button>
            <x-filament::button wire:click="addStep" color="gray" icon="heroicon-m-plus">
                Add step
            </x-filament::button>
            <x-filament::button wire:click="removeStep" color="gray" icon="heroicon-m-minus" :disabled="$stepCount <= 1">
                Remove last step
            </x-filament::button>
            <x-filament::button wire:click="loadGrid" color="gray" icon="heroicon-m-arrow-uturn-left">
                Discard changes
            </x-filament::button>
            <span wire:dirty class="text-sm font-medium text-warning-600 dark:text-warning-400">Unsaved changes</span>
        </div>
    @endif
</div>
