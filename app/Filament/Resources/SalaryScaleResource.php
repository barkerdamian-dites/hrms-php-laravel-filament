<?php

namespace App\Filament\Resources;

use App\Enums\ScaleAmountPeriod;
use App\Filament\Resources\SalaryScaleResource\Pages;
use App\Models\SalaryScale;
use App\Services\SalaryScaleFileReader;
use App\Services\SalaryScaleService;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class SalaryScaleResource extends Resource
{
    protected static ?string $model = SalaryScale::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::TableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll & Compensation';

    protected static ?int $navigationSort = 2;

    /** @return array<int, Component|Field> */
    public static function detailFields(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(255)
                ->placeholder('Government Salary Scale 2027')
                ->helperText('A name people will recognise, usually including the year.'),
            DatePicker::make('effective_from')
                ->label('In force from')
                ->native(false)
                ->required()
                ->default(today()->startOfYear())
                ->helperText('From this date everyone on the scale is paid this version\'s amount for their grade and step.'),
            Select::make('currency_code')
                ->label('Currency')
                ->native(false)
                ->options(config('currency'))
                ->default('USD')
                ->searchable()
                ->required(),
            ToggleButtons::make('amount_period')
                ->label('Amounts in the scale are')
                ->options(ScaleAmountPeriod::class)
                ->default(ScaleAmountPeriod::Annual)
                ->inline()
                ->required()
                ->helperText('For annual salaries, employees are paid a twelfth of the amount each month.'),
            Select::make('salary_structure_id')
                ->label('Pay template')
                ->native(false)
                ->relationship('salaryStructure', 'name', fn ($query) => $query->where('is_active', true))
                ->preload()
                ->helperText('The salary structure (allowances and deductions) used for salaries paid from this scale. Leave empty to keep each employee\'s current one.'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Scale details')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        ...static::detailFields(),
                        Textarea::make('notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make()
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(6)->schema([
                            TextEntry::make('effective_from')->label('In force from')->date(),
                            TextEntry::make('status')->badge()->state(fn (SalaryScale $record): string => static::statusLabel($record))->color(fn (string $state): string => static::statusColor($state)),
                            TextEntry::make('currency_code')->label('Currency'),
                            TextEntry::make('amount_period')->label('Amounts are'),
                            TextEntry::make('max_step')->label('Top step'),
                            TextEntry::make('salaryStructure.name')->label('Pay template')->placeholder('Employee\'s current'),
                        ]),
                        TextEntry::make('notes')->placeholder('—')->visible(fn (SalaryScale $record): bool => filled($record->notes)),
                    ]),
                Section::make('Grades and steps')
                    ->description(fn (SalaryScale $record): string => ($record->amount_period === ScaleAmountPeriod::Annual ? 'Annual salary' : 'Monthly basic salary').' for each grade (rows) and step (columns). Yearly increments stop at the last step.')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('matrix')
                            ->hiddenLabel()
                            ->view('filament.infolists.salary-scale-matrix'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('effective_from')
                    ->label('In force from')
                    ->date()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (SalaryScale $record): string => static::statusLabel($record))
                    ->color(fn (string $state): string => static::statusColor($state)),
                TextColumn::make('currency_code')
                    ->label('Currency'),
                TextColumn::make('grades_count')
                    ->label('Grades')
                    ->state(fn (SalaryScale $record): int => count($record->grades())),
                TextColumn::make('max_step')
                    ->label('Top step'),
                TextColumn::make('applied_at')
                    ->label('Applied to employees')
                    ->dateTime()
                    ->placeholder('Not yet')
                    ->toggleable(),
            ])
            ->defaultSort('effective_from', 'desc')
            ->recordUrl(fn (SalaryScale $record): string => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                Actions\ViewAction::make()->label('Open'),
                Actions\EditAction::make()->label('Edit details'),
                Actions\DeleteAction::make(),
            ]);
    }

    /** The scale used to offer grades and steps in forms: the one in force, else the next one coming. */
    public static function referenceScale(): ?SalaryScale
    {
        return SalaryScale::inForceOn(today())
            ?? SalaryScale::query()->orderBy('effective_from')->first();
    }

    /** @return array<string, string> */
    public static function gradeOptions(): array
    {
        $grades = static::referenceScale()?->grades() ?? [];

        return array_combine($grades, $grades) ?: [];
    }

    /** @return array<int, string> */
    public static function stepOptions(): array
    {
        $top = static::referenceScale()?->max_step ?? 9;

        return collect(range(1, $top))->mapWithKeys(fn (int $step): array => [$step => "Step {$step}"])->all();
    }

    public static function amountLabel(?string $grade, mixed $step, mixed $date = null): string
    {
        if (blank($grade) || blank($step)) {
            return 'Choose a grade and step to see the salary.';
        }

        $date = $date ? Carbon::parse($date) : today();
        $scale = SalaryScale::inForceOn($date);
        $amount = $scale?->amountFor($grade, (int) $step);

        if ($amount === null) {
            return $scale
                ? "The scale \"{$scale->name}\" has no amount for grade {$grade}, step {$step}."
                : 'No salary scale is in force on '.$date->toFormattedDateString().'.';
        }

        $monthly = Number::currency($scale->amount_period->toMonthly($amount), $scale->currency_code);

        return $scale->amount_period === ScaleAmountPeriod::Annual
            ? "Monthly basic salary: {$monthly} (".Number::currency($amount, $scale->currency_code)." a year, {$scale->name})"
            : "Monthly basic salary: {$monthly} ({$scale->name})";
    }

    public static function statusLabel(SalaryScale $scale): string
    {
        if ($scale->effective_from->isFuture()) {
            return 'Upcoming';
        }

        return SalaryScale::inForceOn(today())?->is($scale) ? 'In force' : 'Superseded';
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'In force' => 'success',
            'Upcoming' => 'info',
            default => 'gray',
        };
    }

    public static function fileUpload(): FileUpload
    {
        return FileUpload::make('file')
            ->label('Scale file (.xlsx or .csv)')
            ->disk('local')
            ->directory('salary-scale-imports')
            ->acceptedFileTypes([
                'text/csv',
                'text/plain',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->storeFileNamesIn('file_name')
            ->required()
            ->helperText('One row per grade: the grade in the first column, then the amount for step 1, step 2 … in the following columns. A header row and title rows are skipped.');
    }

    /**
     * Read an uploaded scale file and delete it.
     *
     * @param  array<string, mixed>  $data
     * @return array{points: array<int, array{grade: string, step: int, amount: float}>, grades: array<int, string>, max_step: int}|null
     */
    public static function readUpload(array $data): ?array
    {
        $file = $data['file'] instanceof TemporaryUploadedFile ? $data['file']->getRealPath() : Storage::disk('local')->path($data['file']);

        try {
            return app(SalaryScaleFileReader::class)->read($file, $data['file_name'] ?? null);
        } catch (InvalidArgumentException $exception) {
            Notification::make()->danger()->title('The scale could not be read')->body($exception->getMessage())->send();

            return null;
        } finally {
            if (is_string($data['file'])) {
                Storage::disk('local')->delete($data['file']);
            }
        }
    }

    public static function uploadAction(): Actions\Action
    {
        return Actions\Action::make('upload')
            ->label('Upload scale')
            ->icon(Heroicon::ArrowUpTray)
            ->authorize(fn (): bool => static::canCreate())
            ->modalWidth('2xl')
            ->schema([
                Grid::make(2)->schema(static::detailFields()),
                static::fileUpload(),
            ])
            ->action(function (array $data, Actions\Action $action) {
                $parsed = static::readUpload($data);

                if ($parsed === null) {
                    $action->halt();
                }

                $scale = app(SalaryScaleService::class)->createScale(
                    collect($data)->only(['name', 'effective_from', 'currency_code', 'amount_period', 'salary_structure_id'])->all(),
                    $parsed['points'],
                );

                Notification::make()
                    ->success()
                    ->title('Salary scale uploaded')
                    ->body(count($parsed['grades']).' grades, steps 1–'.$parsed['max_step'].'. Check the amounts below.')
                    ->send();

                return redirect(static::getUrl('view', ['record' => $scale]));
            });
    }

    public static function newVersionAction(): Actions\Action
    {
        return Actions\Action::make('newVersion')
            ->label('New version')
            ->icon(Heroicon::DocumentDuplicate)
            ->color('gray')
            ->authorize(fn (): bool => static::canCreate())
            ->visible(fn (): bool => SalaryScale::exists())
            ->modalDescription('Copies a scale with every amount changed by a percentage, e.g. a 3% cost-of-living increase. You can adjust individual amounts afterwards.')
            ->schema([
                Select::make('source_id')
                    ->label('Copy from')
                    ->native(false)
                    ->options(fn (): array => SalaryScale::query()->orderByDesc('effective_from')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => SalaryScale::inForceOn(today())?->id)
                    ->required(),
                TextInput::make('percentage')
                    ->label('Change all amounts by (%)')
                    ->numeric()
                    ->default(0)
                    ->required(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                DatePicker::make('effective_from')
                    ->label('In force from')
                    ->native(false)
                    ->default(today()->addYear()->startOfYear())
                    ->required(),
            ])
            ->action(function (array $data) {
                $scale = app(SalaryScaleService::class)->copyWithChange(
                    SalaryScale::findOrFail($data['source_id']),
                    ['name' => $data['name'], 'effective_from' => $data['effective_from']],
                    (float) $data['percentage'],
                );

                Notification::make()->success()->title('New scale version created')->send();

                return redirect(static::getUrl('view', ['record' => $scale]));
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalaryScales::route('/'),
            'view' => Pages\ViewSalaryScale::route('/{record}'),
            'edit' => Pages\EditSalaryScale::route('/{record}/edit'),
        ];
    }
}
