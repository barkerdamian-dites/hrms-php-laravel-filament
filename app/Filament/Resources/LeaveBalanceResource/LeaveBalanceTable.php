<?php

namespace App\Filament\Resources\LeaveBalanceResource;

use App\Filament\Resources\UnitResource;
use App\Models\Employer;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Services\LeaveBalanceCalculator;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * Every employee's live balance of one leave type: the same figures employees and approvers see.
 */
class LeaveBalanceTable
{
    /** @var WeakMap<Employer, array<int, array<string, int|float>>> Balances already worked out, by employee and leave type. */
    private WeakMap $balances;

    /** @var Collection<int, LeaveType> Leave types with a balance, annual leave first. */
    private Collection $types;

    public function __construct(private LeaveBalanceCalculator $calculator)
    {
        $this->balances = new WeakMap;
        $this->types = LeaveType::query()
            ->whereIn('id', LeavePolicy::query()->where('accrual_enabled', true)->select('leave_type_id'))
            ->orderBy('id')
            ->get()
            ->sortByDesc(fn (LeaveType $type): bool => $type->isAnnual())
            ->keyBy('id');
    }

    public static function configure(Table $table): Table
    {
        return app(self::class)->build($table);
    }

    private function build(Table $table): Table
    {
        return $table
            ->query(Employer::query()->with(['department', 'unit', 'ministry']))
            ->columns([
                TextColumn::make('full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn (Employer $record): string => $record->getTranslation('full_name', 'en'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('department.name')
                    ->label('Department')
                    ->formatStateUsing(fn (Employer $record): ?string => $record->department?->getTranslation('name', 'en'))
                    ->placeholder('—')
                    ->toggleable(),
                UnitResource::column()
                    ->toggleable(),
                TextColumn::make('ministry.name')
                    ->label('Ministry')
                    ->formatStateUsing(fn (Employer $record): ?string => $record->ministry?->getTranslation('name', 'en'))
                    ->toggleable(isToggledHiddenByDefault: true),
                $this->amountColumn('minutes', 'Available')
                    ->weight('bold')
                    ->color(fn (Employer $record, HasTable $livewire): string => match (true) {
                        $this->balance($record, $livewire)['minutes'] <= 0 => 'danger',
                        $this->balance($record, $livewire)['minutes'] <= 3 * 480 => 'warning',
                        default => 'success',
                    }),
                $this->amountColumn('accrued', 'Earned'),
                $this->amountColumn('long_service', 'Long service')
                    ->visible(fn (HasTable $livewire): bool => (bool) $this->type($livewire)?->isAnnual()),
                $this->amountColumn('carried', 'Carried over'),
                $this->amountColumn('adjusted', 'Adjusted'),
                $this->amountColumn('used', 'Used'),
                $this->amountColumn('pending', 'Waiting'),
            ])
            ->filters([
                SelectFilter::make('leave_type')
                    ->label('Leave type')
                    ->options($this->types->map(fn (LeaveType $type): string => $type->getTranslation('name', 'en'))->all())
                    ->default($this->types->first()?->id)
                    ->selectablePlaceholder(false)
                    ->indicateUsing(fn (): array => [])
                    ->native(false)
                    ->query(fn ($query) => $query),
                SelectFilter::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('department_id')
                    ->label('Department')
                    ->relationship('department', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                UnitResource::filter(),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->paginationPageOptions([10, 25, 50, 100])
            ->emptyStateHeading('No employees')
            ->defaultSort('id');
    }

    /** A figure of the balance, in the leave type's own unit. */
    private function amountColumn(string $figure, string $label): TextColumn
    {
        return TextColumn::make($figure)
            ->label($label)
            ->placeholder('—')
            ->state(function (Employer $record, HasTable $livewire) use ($figure): ?string {
                $isHours = $this->type($livewire)?->default_unit === 'HOUR';
                $amount = round($this->balance($record, $livewire)[$figure] / ($isHours ? 60 : 480), 1);

                return $amount === 0.0 && in_array($figure, ['long_service', 'carried', 'adjusted', 'pending'], true) ? null : ($figure === 'adjusted' && $amount > 0 ? '+' : '').$amount.($isHours ? ' hours' : ' days');
            });
    }

    private function type(HasTable $livewire): ?LeaveType
    {
        return $this->types->get((int) ($livewire->getTableFilterState('leave_type')['value'] ?? 0)) ?? $this->types->first();
    }

    /** @return array<string, int|float> */
    private function balance(Employer $employee, HasTable $livewire): array
    {
        $typeId = $this->type($livewire)?->id ?? 0;
        $known = $this->balances[$employee] ?? [];
        $known[$typeId] ??= $this->calculator->getBalance($employee, $typeId);
        $this->balances[$employee] = $known;

        return $known[$typeId];
    }
}
