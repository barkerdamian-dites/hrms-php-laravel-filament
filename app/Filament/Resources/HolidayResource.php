<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Resources\HolidayResource\Pages;
use App\Models\Holiday;
use BackedEnum;
use Closure;
use Filament\Actions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/** Public holidays: days off for every government worker. */
class HolidayResource extends Resource
{
    use HasTranslatableFields;

    protected static ?string $model = Holiday::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::CalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Organization';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        $otherLocales = array_diff(static::getLocales(), ['en']);

        return $schema
            ->schema([
                DatePicker::make('date')
                    ->native(false)
                    ->displayFormat('D, j M Y')
                    ->required()
                    ->rules([
                        fn (?Holiday $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $taken = Holiday::query()
                                ->whereDate('date', $value)
                                ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                                ->exists();

                            if ($taken) {
                                $fail('There is already a holiday on this date.');
                            }
                        },
                    ]),
                TextInput::make('name.en')
                    ->label('Name')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('Independence Day'),
                Section::make('Name in other languages')
                    ->description('Optional. Shown to people using the system in these languages.')
                    ->collapsed()
                    ->compact()
                    ->columnSpanFull()
                    ->schema(array_map(
                        fn (string $locale): TextInput => TextInput::make("name.{$locale}")
                            ->label(static::getLocaleLabels()[$locale])
                            ->maxLength(255),
                        array_values($otherLocales),
                    )),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')
                    ->date('D, j M Y')
                    ->sortable(),
                TextColumn::make('name')
                    ->formatStateUsing(fn (Holiday $record): string => $record->getTranslation('name', 'en'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('name->en', 'like', "%{$search}%"))
                    ->weight('medium'),
                TextColumn::make('when')
                    ->label('')
                    ->state(fn (Holiday $record): ?string => match (true) {
                        $record->date->isToday() => 'Today',
                        $record->date->isFuture() => $record->date->diffForHumans(today(), ['syntax' => 1, 'parts' => 1]).' away',
                        default => null,
                    })
                    ->badge()
                    ->color(fn (Holiday $record): string => $record->date->isToday() ? 'success' : 'gray'),
            ])
            ->defaultSort('date')
            ->paginated(false)
            ->emptyStateHeading('No holidays this year')
            ->emptyStateDescription('Add one, or open last year\'s tab, select its holidays and copy them forward.')
            ->recordActions([
                Actions\EditAction::make()->modalWidth('lg'),
                Actions\DeleteAction::make(),
            ])
            ->toolbarActions(array_map(static::alwaysVisible(...), [
                Actions\BulkAction::make('copyToNextYear')
                    ->label('Copy to next year')
                    ->icon(Heroicon::DocumentDuplicate)
                    ->color('gray')
                    ->authorize(fn (): bool => static::canCreate())
                    ->requiresConfirmation()
                    ->modalDescription('Each selected holiday is added on the same day and month next year. Holidays that move each year (such as religious holidays) should be corrected afterwards.')
                    ->action(function (Collection $records): void {
                        $copied = 0;

                        foreach ($records as $holiday) {
                            $copied += (int) static::copyToNextYear($holiday);
                        }

                        Notification::make()
                            ->success()
                            ->title($copied.' '.str('holiday')->plural($copied).' copied to next year')
                            ->body($copied < $records->count() ? ($records->count() - $copied).' were already there and were skipped.' : null)
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                Actions\DeleteBulkAction::make()
                    ->label('Delete selected'),
            ]));
    }

    /**
     * Keep a bulk button on screen when nothing is ticked, greyed out with a hint, so people can see it exists.
     */
    public static function alwaysVisible(Actions\BulkAction $action): Actions\BulkAction
    {
        return $action->extraAttributes([
            'x-show' => 'true',
            'x-bind:disabled' => '! getSelectedRecordsCount()',
            'x-bind:style' => "getSelectedRecordsCount() ? '' : 'opacity: .45; filter: grayscale(1)'",
            'x-tooltip' => "getSelectedRecordsCount() ? null : { content: 'Tick one or more holidays first', theme: \$store.theme }",
        ]);
    }

    /** Add the holiday on the same day next year, unless that date already has one. */
    public static function copyToNextYear(Holiday $holiday): bool
    {
        $date = $holiday->date->copy()->addYearNoOverflow();

        if (Holiday::whereDate('date', $date)->exists()) {
            return false;
        }

        Holiday::create(['date' => $date, 'name' => $holiday->getTranslations('name')]);

        return true;
    }

    /** @return array<string, string> Years that have holidays, plus this year and next. */
    public static function yearOptions(): array
    {
        return Holiday::query()
            ->pluck('date')
            ->map(fn ($date): int => $date->year)
            ->push(today()->year, today()->year + 1)
            ->unique()
            ->sortDesc()
            ->mapWithKeys(fn (int $year): array => [(string) $year => (string) $year])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHolidays::route('/'),
        ];
    }
}
