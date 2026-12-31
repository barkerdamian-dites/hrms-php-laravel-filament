<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use App\Services\EmployeeLoginService;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;
use STS\FilamentImpersonate\Actions\Impersonate;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Users;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                FileUpload::make('avatar')
                    ->label('Avatar')
                    ->directory('avatars')
                    ->disk('public')
                    ->image()
                    ->maxSize(5120)
                    ->imageEditor()
                    ->circleCropper()
                    ->columnSpanFull()
                    ->helperText('Optional profile photo shown next to the user\'s name in the admin panel. Max 5MB.'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->helperText('The display name shown in the admin panel and in audit logs (e.g. "Created by").'),
                TextInput::make('email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255)
                    ->helperText('Used to log in. Use the same address as on their employee record, so GovHR knows who they are and where they work.'),
                TextInput::make('password')
                    ->password()
                    ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->minLength(8)
                    ->maxLength(64)
                    ->revealable(true)
                    ->rules(['nullable', 'min:8', 'max:64'])
                    ->helperText('Required when creating a new user. Leave blank when editing to keep the existing password. Minimum 8 characters, maximum 64.'),
                Select::make('roles')
                    ->relationship('roles', 'name')
                    ->native(false)
                    ->label('Roles')
                    ->helperText('Roles control what this user can see and do in the system. Assign the role that matches their responsibilities (e.g. HR, Manager, Admin).'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employer.department', 'employer.unit', 'employer.ministry']))
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                ImageColumn::make('avatar')
                    ->circular()
                    ->defaultImageUrl(fn ($record) => 'https://ui-avatars.com/api/?name='.urlencode($record->name).'&color=7F9CF5&background=EBF4FF'),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->description(fn (User $record): ?string => $record->must_change_password ? 'Still on a temporary password' : null)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('employer.full_name')
                    ->label('Employee')
                    ->state(fn (User $record): ?string => $record->employer?->getTranslation('full_name', 'en'))
                    ->description(fn (User $record): ?string => $record->employer?->workplace())
                    ->placeholder('No employee with this email'),
                TextColumn::make('email_verified_at')
                    ->label('Verified')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\Action::make('emailTemporaryPassword')
                    ->label('Email temporary password')
                    ->icon(Heroicon::Envelope)
                    ->color('gray')
                    ->authorize('update')
                    ->hidden(fn (User $record): bool => $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record): string => "A new temporary password will be sent to {$record->email}. Their current password stops working, and they choose a new one when they sign in.")
                    ->modalSubmitActionLabel('Send')
                    ->action(function (User $record, EmployeeLoginService $logins): void {
                        $logins->emailTemporaryPassword($record)
                            ? Notification::make()->title('Temporary password sent')->success()->send()
                            : Notification::make()->title('The email could not be sent')->body('Their password has not been changed.')->danger()->send();
                    }),
                Impersonate::make()
                    ->redirectTo(route('filament.admin.home')),
            ])
            ->toolbarActions([])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    // Global search configuration

    protected static bool $isGloballySearchable = true;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;
}
