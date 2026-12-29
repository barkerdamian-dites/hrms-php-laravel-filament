<?php

namespace App\Filament\Resources;

use App\Enums\LeaveLedgerEntryType;
use App\Filament\Resources\LeaveLedgerEntryResource\Pages;
use App\Models\Employer;
use App\Models\LeaveLedgerEntry;
use App\Models\Ministry;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class LeaveLedgerEntryResource extends Resource
{
    protected static ?string $model = LeaveLedgerEntry::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::InformationCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Leave Management';

    protected static ?int $navigationSort = 5;

    /** Leave earned and taken is recorded by the app, so only HR's own entries can be changed. */
    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return self::isChangeable($record) ? parent::getEditAuthorizationResponse($record) : Response::deny();
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return self::isChangeable($record) ? parent::getDeleteAuthorizationResponse($record) : Response::deny();
    }

    private static function isChangeable(Model $record): bool
    {
        return $record instanceof LeaveLedgerEntry && $record->entry_type?->changesBalance();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Grid::make(3)->schema([
                    Select::make('employer_id')
                        ->native(false)
                        ->label('Employee')
                        ->relationship('employer', 'full_name')
                        ->getOptionLabelFromRecordUsing(fn (Employer $record) => $record->getTranslation('full_name', 'en'))
                        ->required()
                        ->searchable()
                        ->preload(),
                    Select::make('ministry_id')
                        ->native(false)
                        ->label('Ministry')
                        ->relationship('ministry', 'name')
                        ->getOptionLabelFromRecordUsing(fn (Ministry $record) => $record->getTranslation('name', 'en'))
                        ->required()
                        ->searchable()
                        ->preload(),
                    Select::make('leave_type_id')
                        ->native(false)
                        ->label('Leave Type')
                        ->relationship('leaveType', 'name')
                        ->required()
                        ->searchable()
                        ->preload(),
                ]),
                Grid::make(3)->schema([
                    Select::make('leave_request_id')
                        ->native(false)
                        ->label('Leave Request')
                        ->relationship('leaveRequest', 'id')
                        ->searchable()
                        ->preload()
                        ->helperText('Optional. Link this entry to the leave request that caused it. Leave empty for manual adjustments not tied to a specific request.'),
                    Select::make('entry_type')
                        ->native(false)
                        ->options(LeaveLedgerEntryType::changeableLabels())
                        ->required()
                        ->live()
                        ->helperText(fn (Get $get): string => ($get('entry_type') instanceof LeaveLedgerEntryType ? $get('entry_type') : LeaveLedgerEntryType::tryFrom((string) $get('entry_type'))) === LeaveLedgerEntryType::Expiry
                            ? 'Takes away unused leave that has run out.'
                            : 'Adds leave or takes it away, for example to correct a mistake.'),
                    TextInput::make('amount_minutes')
                        ->label('Amount')
                        ->numeric()
                        ->required()
                        ->suffix('min')
                        ->helperText('In minutes. 480 = 1 full day (8 hrs). To take leave away with an adjustment, put a minus sign in front: -480 takes away 1 day.'),
                ]),
                Grid::make(2)->schema([
                    DatePicker::make('occurred_on')
                        ->native(false)
                        ->label('Occurred On')
                        ->required()
                        ->helperText('The date this happened. An adjustment only counts in the leave year this date is in.'),
                    Textarea::make('note')
                        ->maxLength(65535)
                        ->helperText('Optional. Briefly explain why this entry exists, especially for manual adjustments (e.g. "Correction for miscalculated accrual in Jan 2026").'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('employer.full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn ($record) => $record->employer?->getTranslation('full_name', 'en'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('ministry.name')
                    ->label('Ministry')
                    ->formatStateUsing(fn ($record) => $record->ministry?->getTranslation('name', 'en'))
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('leaveType.name')
                    ->label('Leave Type')
                    ->sortable(),
                TextColumn::make('entry_type')
                    ->badge()
                    ->color(fn ($state): string => ($state instanceof LeaveLedgerEntryType ? $state : LeaveLedgerEntryType::tryFrom($state))?->color() ?? 'gray')
                    ->formatStateUsing(fn ($state): string => ($state instanceof LeaveLedgerEntryType ? $state : LeaveLedgerEntryType::tryFrom($state))?->label() ?? $state)
                    ->sortable(),
                TextColumn::make('amount_minutes')
                    ->label('Amount (min)')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('occurred_on')
                    ->date()
                    ->sortable(),
                TextColumn::make('note')
                    ->limit(40)
                    ->tooltip(fn (LeaveLedgerEntry $record): ?string => $record->note)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('leaveRequest.id')
                    ->label('Request #')
                    ->sortable()
                    ->toggleable()
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('entry_type')
                    ->options(LeaveLedgerEntryType::labels())
                    ->searchable()
                    ->native(false),
                SelectFilter::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->searchable()
                    ->native(false)
                    ->preload(),
                SelectFilter::make('leave_type_id')
                    ->label('Leave Type')
                    ->relationship('leaveType', 'name')
                    ->searchable()
                    ->native(false)
                    ->preload(),
                SelectFilter::make('employer_id')
                    ->label('Employee')
                    ->relationship('employer', 'full_name')
                    ->searchable()
                    ->native(false)
                    ->preload(),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->checkIfRecordIsSelectableUsing(fn (LeaveLedgerEntry $record): bool => self::isChangeable($record))
            ->defaultSort('occurred_on', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveLedgerEntries::route('/'),
            'create' => Pages\CreateLeaveLedgerEntry::route('/create'),
            'edit' => Pages\EditLeaveLedgerEntry::route('/{record}/edit'),
        ];
    }
}
