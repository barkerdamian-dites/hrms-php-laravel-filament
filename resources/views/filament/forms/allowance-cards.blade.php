{{--
    Allowances of a position or an employee as cards, with what they add to the employee's pay.
    $lines come from AllowanceService; $pay is null for positions and employees without a salary.
--}}
@php
    use App\Filament\Resources\AllowanceResource;

    $palette = [
        ['bg-sky-500', 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400'],
        ['bg-emerald-500', 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400'],
        ['bg-amber-500', 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400'],
        ['bg-violet-500', 'bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400'],
        ['bg-rose-500', 'bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400'],
        ['bg-teal-500', 'bg-teal-50 text-teal-600 dark:bg-teal-500/10 dark:text-teal-400'],
    ];
    $colorOf = fn (array $line): array => $palette[$line['allowance']->id % count($palette)];
    $badges = [
        'position' => ['From position', 'gray'],
        'changed' => ['Changed for employee', 'warning'],
        'personal' => ['Employee only', 'info'],
        'off' => ['Turned off', 'danger'],
        'acting' => ['From acting position', 'info'],
    ];
    $addButton = $saved ? $getAction('addAllowance') : null;
    $canAdd = (bool) $addButton?->isVisible();
    $share = fn (float $amount): float => $pay && $pay['total'] > 0 ? round($amount / $pay['total'] * 100, 2) : 0;
@endphp

<div class="space-y-4">
    @if ($acting ?? null)
        <div class="flex gap-3 rounded-xl border border-info-200 bg-info-50 p-4 text-sm text-info-800 dark:border-info-500/30 dark:bg-info-500/10 dark:text-info-200">
            <x-filament::icon icon="heroicon-o-arrows-right-left" class="size-5 shrink-0" />
            <p>
                <span class="font-semibold">Acting as {{ $acting['position'] }}{{ $acting['until'] ? ' until '.$acting['until'] : '' }}.</span>
                @if ($acting['inherits'])
                    These allowances replace their own for now. Their own come back when the acting ends, and can be edited then.
                @else
                    Their own allowances stay the same while acting.
                    @if ($acting['basis'] !== null && $pay)
                        Percentages use their normal salary of {{ AllowanceResource::money($acting['basis'], $pay['currency']) }}.
                    @endif
                @endif
            </p>
        </div>
    @endif

    @if ($pay)
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
            <dl class="flex flex-wrap items-end gap-x-6 gap-y-3">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ ($acting['basis'] ?? null) !== null ? 'Acting salary' : 'Basic salary' }}</dt>
                    <dd class="text-base font-semibold text-gray-950 tabular-nums dark:text-white">{{ AllowanceResource::money($pay['basic'], $pay['currency']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">+ Allowances</dt>
                    <dd class="text-base font-semibold text-gray-950 tabular-nums dark:text-white">{{ AllowanceResource::money($pay['allowances'], $pay['currency']) }}</dd>
                </div>
                @if ($pay['other'] > 0)
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">+ Other earnings (pay template)</dt>
                        <dd class="text-base font-semibold text-gray-950 tabular-nums dark:text-white">{{ AllowanceResource::money($pay['other'], $pay['currency']) }}</dd>
                    </div>
                @endif
                <div class="sm:ms-auto sm:text-end">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Monthly pay before deductions</dt>
                    <dd class="text-xl font-bold text-gray-950 tabular-nums dark:text-white">{{ AllowanceResource::money($pay['total'], $pay['currency']) }}</dd>
                </div>
            </dl>
            <div class="mt-3 flex h-3 gap-0.5 overflow-hidden rounded-full" aria-hidden="true">
                <div class="bg-gray-400 dark:bg-gray-500" style="width: {{ $share($pay['basic']) }}%"></div>
                @foreach ($lines as $line)
                    @if ($line['amount'])
                        <div class="{{ $colorOf($line)[0] }}" style="width: {{ $share($line['amount']) }}%" title="{{ $line['allowance']->getTranslation('name', 'en') }}"></div>
                    @endif
                @endforeach
                @if ($pay['other'] > 0)
                    <div class="bg-gray-600 dark:bg-gray-300" style="width: {{ $share($pay['other']) }}%"></div>
                @endif
            </div>
        </div>
    @elseif ($owner === 'employee' && $saved && $lines->isNotEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">No salary is set yet, so percentages can't be worked out.</p>
    @endif

    @if ($lines->isEmpty())
        <div class="rounded-xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500 dark:border-white/20 dark:text-gray-400">
            @if (! $saved && $owner === 'position')
                Save the position first, then add its allowances here.
            @elseif ($owner === 'employee' && ! $position)
                Choose a position to see its allowances.
            @elseif ($owner === 'employee')
                {{ $position }} has no allowances.
            @else
                No allowances yet.
            @endif
            @if ($canAdd)
                <div class="mt-3">{{ $addButton }}</div>
            @endif
        </div>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($lines as $line)
                @php
                    $source = $line['source'];
                    $id = $line['allowance']->id;
                    $isOff = $source === 'off';
                    $actions = match (true) {
                        ! $saved, $source === 'acting' => [],
                        $owner === 'position', $source === 'personal' => [['editAllowance', []], ['removeAllowance', []]],
                        $source === 'changed' => [['editAllowance', []], ['resetAllowance', []], ['turnOffAllowance', []]],
                        $isOff => [['resetAllowance', ['off' => true]]],
                        default => [['editAllowance', []], ['turnOffAllowance', []]],
                    };
                    $buttons = collect($actions)
                        ->map(fn (array $item) => $getAction($item[0])(['allowance' => $id, ...$item[1]]))
                        ->filter(fn ($action): bool => $action->isVisible());
                @endphp
                <li wire:key="allowance-{{ $id }}-{{ $source }}" @class([
                    'flex flex-col rounded-xl border bg-white p-4 dark:bg-gray-900',
                    'border-dashed border-gray-300 dark:border-white/20' => $isOff,
                    'border-gray-200 dark:border-white/10' => ! $isOff,
                ])>
                    <div class="flex items-start gap-3">
                        <span @class(['flex size-10 shrink-0 items-center justify-center rounded-lg', $colorOf($line)[1] => ! $isOff, 'bg-gray-100 text-gray-400 dark:bg-white/5' => $isOff])>
                            <x-filament::icon :icon="$line['allowance']->icon->getIcon()" class="size-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p @class(['text-sm font-semibold [overflow-wrap:anywhere]', 'text-gray-950 dark:text-white' => ! $isOff, 'text-gray-500 line-through dark:text-gray-400' => $isOff])>{{ $line['allowance']->getTranslation('name', 'en') }}</p>
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ AllowanceResource::describe($line['type'], $line['value']) }}</p>
                        </div>
                    </div>
                    @if ($owner === 'employee')
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <x-filament::badge size="sm" :color="$badges[$source][1]">{{ $badges[$source][0] }}</x-filament::badge>
                            @if ($pay && ! $isOff)
                                <span class="text-sm font-semibold text-gray-950 tabular-nums dark:text-white">{{ AllowanceResource::money($line['amount'], $pay['currency']) }}</span>
                            @endif
                        </div>
                        @if ($source === 'changed')
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Position gives {{ AllowanceResource::describe($line['default']['type'], $line['default']['value']) }}</p>
                        @endif
                    @endif
                    @if ($buttons->isNotEmpty())
                        <div class="mt-auto flex flex-wrap gap-x-4 gap-y-2 pt-3">
                            @foreach ($buttons as $button)
                                {{ $button }}
                            @endforeach
                        </div>
                    @endif
                </li>
            @endforeach
            @if ($canAdd)
                <li class="flex min-h-28 items-center justify-center rounded-xl border border-dashed border-gray-300 p-4 dark:border-white/20">{{ $addButton }}</li>
            @endif
        </ul>
    @endif
</div>
