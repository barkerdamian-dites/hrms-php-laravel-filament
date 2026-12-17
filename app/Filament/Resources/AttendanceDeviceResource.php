<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AttendanceDeviceResource\Pages;
use App\Models\AttendanceDevice;
use App\Models\Ministry;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AttendanceDeviceResource extends Resource
{
    protected static ?string $model = AttendanceDevice::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::FingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Attendance';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('ministry_id')
                    ->native(false)
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Ministry $record) => $record->getTranslation('name', 'en'))
                    ->required()
                    ->searchable()
                    ->preload()
                    ->helperText('The ministry where this device is physically installed.'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->helperText('A friendly label for this device (e.g. "Main Entrance", "Warehouse Gate"). Shown when linking attendance events to a device.'),
                TextInput::make('vendor')
                    ->maxLength(255)
                    ->nullable()
                    ->helperText('Optional. The manufacturer name (e.g. ZKTeco, Hikvision). Useful for maintenance records.'),
                TextInput::make('mac_address')
                    ->label('MAC Address')
                    ->maxLength(17)
                    ->nullable()
                    ->placeholder('a4:d5:c2:62:3e:31')
                    ->helperText('The device MAC address. Used to match incoming events to this device record.'),
                TextInput::make('ip_address')
                    ->label('IP Address')
                    ->maxLength(45)
                    ->nullable()
                    ->helperText('The device\'s local network IP address (e.g. 192.168.1.200).'),
                TextInput::make('port')
                    ->numeric()
                    ->nullable(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('ministry.name')
                    ->formatStateUsing(fn ($record) => $record->ministry?->getTranslation('name', 'en'))
                    ->sortable(),
                TextColumn::make('mac_address')
                    ->label('MAC Address')
                    ->searchable()
                    ->placeholder('XX:XX:XX:XX:XX:XX'),
                TextColumn::make('vendor')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('ip_address')
                    ->label('IP Address')
                    ->sortable(),
                TextColumn::make('port')
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->native(false)
                    ->searchable()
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
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAttendanceDevices::route('/'),
            'create' => Pages\CreateAttendanceDevice::route('/create'),
            'edit' => Pages\EditAttendanceDevice::route('/{record}/edit'),
        ];
    }
}
