<?php

namespace App\Filament\Resources;

use App\Enums\ApproverType;
use App\Enums\EmploymentActionType;
use App\Enums\RoleScope;
use App\Filament\Resources\ApprovalWorkflowResource\Pages;
use App\Models\ApprovalWorkflow;
use App\Models\Ministry;
use App\Models\User;
use BackedEnum;
use BezhanSalleh\FilamentShield\Support\Utils;
use Closure;
use Filament\Actions;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Spatie\Permission\Models\Role;
use UnitEnum;

/**
 * Defines who must approve each kind of employment action, and in what order.
 */
class ApprovalWorkflowResource extends Resource
{
    protected static ?string $model = ApprovalWorkflow::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::ShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Approval Workflows';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Workflow')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        Select::make('action_type')
                            ->label('Employment action')
                            ->options(EmploymentActionType::labels())
                            ->native(false)
                            ->required(),
                        Select::make('ministry_id')
                            ->label('Applies to')
                            ->placeholder('All ministries')
                            ->helperText('A ministry\'s own workflow is used in place of the one for all ministries.')
                            ->options(fn (): array => Ministry::query()->hierarchyOrder()->get()->mapWithKeys(fn (Ministry $ministry): array => [$ministry->id => $ministry->displayName()])->all())
                            ->native(false),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->inline(false),
                        Textarea::make('description')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Approval steps')
                    ->description('Steps run in order. Every step must approve; a rejection at any step rejects the action. A direct-manager step is skipped when the employee has no manager, and the manager approves from the employee portal.')
                    ->schema([
                        Repeater::make('steps')
                            ->relationship()
                            ->hiddenLabel()
                            ->orderColumn('step')
                            ->reorderableWithButtons()
                            ->minItems(1)
                            ->required()
                            ->defaultItems(1)
                            ->addActionLabel('Add approval step')
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                TextInput::make('name')
                                    ->label('Step name')
                                    ->placeholder('e.g. HR review')
                                    ->required()
                                    ->maxLength(255),
                                Select::make('approver_type')
                                    ->label('Approved by')
                                    ->options(ApproverType::labels())
                                    ->native(false)
                                    ->required()
                                    ->live(),
                                Select::make('role_id')
                                    ->label('Role')
                                    ->options(fn (): array => Role::where('guard_name', 'web')->orderBy('name')->pluck('name', 'id')->all())
                                    ->native(false)
                                    ->live()
                                    ->visible(fn (Get $get): bool => $get('approver_type') === ApproverType::Role->value)
                                    ->required(fn (Get $get): bool => $get('approver_type') === ApproverType::Role->value),
                                static::roleScopeSelect('employee', fn (Get $get): bool => $get('approver_type') === ApproverType::Role->value),
                                Select::make('user_id')
                                    ->label('User')
                                    ->options(fn (): array => User::orderBy('name')->pluck('name', 'id')->all())
                                    ->searchable()
                                    ->native(false)
                                    ->visible(fn (Get $get): bool => $get('approver_type') === ApproverType::User->value)
                                    ->required(fn (Get $get): bool => $get('approver_type') === ApproverType::User->value),
                            ])
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => static::cleanStep($data))
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => static::cleanStep($data)),
                    ]),
            ])
            ->columns(1);
    }

    /**
     * Which holders of the chosen role can approve. Shared by every workflow that takes a role. Not asked for super
     * admins, who can always approve.
     *
     * @param  string  $whose  Whose ministry or department "own" means, e.g. "employee"
     */
    public static function roleScopeSelect(string $whose, Closure $isRole, string $name = 'role_scope', string $roleField = 'role_id'): Select
    {
        return Select::make($name)
            ->label('Who with this role')
            ->options(RoleScope::options($whose))
            ->default(RoleScope::Anyone->value)
            ->afterStateHydrated(fn (Select $component, mixed $state) => $component->state(RoleScope::of($state)->value))
            ->dehydrateStateUsing(fn (mixed $state): string => RoleScope::of($state)->value)
            ->selectablePlaceholder(false)
            ->native(false)
            ->live()
            ->visible(fn (Get $get): bool => $isRole($get) && filled($get($roleField)) && (int) $get($roleField) !== Role::where('name', Utils::getSuperAdminName())->value('id'))
            ->helperText(fn (Get $get): ?string => match (RoleScope::of($get($name))) {
                RoleScope::Anyone => null,
                RoleScope::Ministry => 'Where they work comes from the employee record with the same email address as their login.',
                RoleScope::Department => "Where they work comes from the employee record with the same email address as their login. If the {$whose} has no department, the ministry is used.",
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function cleanStep(array $data): array
    {
        $type = ApproverType::tryFrom((string) ($data['approver_type'] ?? ''));

        $data['role_id'] = $type === ApproverType::Role ? ($data['role_id'] ?? null) : null;
        $data['role_scope'] = $type === ApproverType::Role ? ($data['role_scope'] ?? RoleScope::Anyone->value) : RoleScope::Anyone->value;
        $data['user_id'] = $type === ApproverType::User ? ($data['user_id'] ?? null) : null;

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['steps', 'ministry']))
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('action_type')->label('Action')->badge(),
                TextColumn::make('ministry.name')
                    ->label('Applies to')
                    ->formatStateUsing(fn (ApprovalWorkflow $record): string => $record->ministry?->displayName() ?? 'All ministries')
                    ->placeholder('All ministries'),
                TextColumn::make('chain')
                    ->label('Approval chain')
                    ->state(fn (ApprovalWorkflow $record): string => $record->steps->pluck('name')->implode(' → ') ?: '—')
                    ->wrap(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('action_type')->label('Action')->options(EmploymentActionType::labels()),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->defaultSort('action_type');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApprovalWorkflows::route('/'),
            'create' => Pages\CreateApprovalWorkflow::route('/create'),
            'edit' => Pages\EditApprovalWorkflow::route('/{record}/edit'),
        ];
    }
}
