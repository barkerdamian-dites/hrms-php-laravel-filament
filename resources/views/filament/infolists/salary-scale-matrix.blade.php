@php
    $scale = $getRecord();
    $matrix = $scale->matrix();
    $steps = collect($matrix)->flatMap(fn ($row) => array_keys($row))->unique()->sort()->values();
@endphp

@if ($matrix === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">No amounts yet. Use “Replace amounts from file” to upload them.</p>
@else
    <div class="overflow-x-auto rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2 text-start font-semibold text-gray-950 dark:text-white">Grade</th>
                    @foreach ($steps as $step)
                        <th class="px-3 py-2 text-end font-semibold text-gray-950 dark:text-white">Step {{ $step }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                @foreach ($matrix as $grade => $amounts)
                    <tr class="hover:bg-gray-50 dark:hover:bg-white/5">
                        <th class="px-3 py-2 text-start font-medium text-gray-950 dark:text-white">{{ $grade }}</th>
                        @foreach ($steps as $step)
                            <td class="px-3 py-2 text-end text-gray-700 dark:text-gray-300">
                                {{ isset($amounts[$step]) ? number_format($amounts[$step], 2) : '—' }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
