<?php

namespace App\Filament\Concerns;

use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Models\Unit;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/** The form field, column and filter for the head of estimates, wherever it is shown. */
class HeadOfEstimates
{
    /** @param  Closure|null  $parent  Finds the ministry or department whose number is used when this is left empty. */
    public static function field(?Closure $parent = null): TextInput
    {
        return TextInput::make('head_of_estimates')
            ->label('Head of estimates')
            ->trim()
            ->inputMode('numeric')
            ->maxLength(20)
            ->regex('/^\d+$/')
            ->validationMessages(['regex' => 'Enter numbers only.'])
            ->placeholder(function (TextInput $component) use ($parent): ?string {
                $source = $parent ? $component->evaluate($parent)?->headOfEstimatesSource() : null;

                return $source ? "{$source->head_of_estimates} (from {$source->displayName()})" : null;
            })
            ->helperText($parent
                ? 'The number its employees are paid from. Leave empty to use the one above it.'
                : 'The number its employees are paid from. Departments and units without their own use this one.');
    }

    /** For ministries, departments, units and employees. */
    public static function column(): TextColumn
    {
        return TextColumn::make('head_of_estimates')
            ->label('Head of estimates')
            ->state(fn (Ministry|Department|Unit|Employer $record): ?string => $record->effectiveHeadOfEstimates())
            ->description(function (Ministry|Department|Unit|Employer $record): ?string {
                $source = $record->headOfEstimatesSource();

                return $source === null || $source->is($record) || $record instanceof Employer ? null : "From {$source->displayName()}";
            })
            ->placeholder('—')
            ->toggleable();
    }

    /** The column for lists of employees, which can also be sorted. */
    public static function employeeColumn(): TextColumn
    {
        return static::column()
            ->tooltip(fn (Employer $record): ?string => ($source = $record->headOfEstimatesSource()) ? "From {$source->displayName()}" : null)
            ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(Employer::HEAD_OF_ESTIMATES_SQL.($direction === 'desc' ? ' desc' : ' asc')));
    }

    public static function employeeFilter(): SelectFilter
    {
        return SelectFilter::make('head_of_estimates')
            ->label('Head of estimates')
            ->native(false)
            ->searchable()
            ->options(fn (): array => static::numbersInUse())
            ->query(fn (Builder $query, array $data): Builder => $query->when(filled($data['value'] ?? null), fn (Builder $query): Builder => $query->paidFrom($data['value'])));
    }

    /** @return array<string, string> */
    private static function numbersInUse(): array
    {
        return collect([Ministry::class, Department::class, Unit::class])
            ->flatMap(fn (string $model) => $model::query()->whereNotNull('head_of_estimates')->distinct()->pluck('head_of_estimates'))
            ->filter()
            ->unique()
            ->sort(SORT_NATURAL)
            ->mapWithKeys(fn (string $number): array => [$number => $number])
            ->all();
    }
}
