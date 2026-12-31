<?php

namespace App\Filament\Resources;

use App\Enums\ApplicantStatus;
use App\Filament\Resources\HiringWorkflowResource\Pages;
use App\Models\Department;
use App\Models\Employer;
use App\Models\HiringWorkflow;
use App\Models\Ministry;
use App\Models\Position;
use App\Services\HiringWorkflowService;
use App\Services\LeaveApprovalChain;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use UnitEnum;

/**
 * Defines the stages a job application goes through and who decides each one.
 */
class HiringWorkflowResource extends Resource
{
    protected static ?string $model = HiringWorkflow::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::ArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Recruitment';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Workflow')
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')
                            ->placeholder('e.g. Standard hiring')
                            ->required()
                            ->maxLength(255),
                        Select::make('ministry_id')
                            ->label('Default for')
                            ->placeholder('All ministries')
                            ->helperText('A ministry\'s own workflow is used in place of the one for all ministries. A job opening can also pick a different one.')
                            ->options(fn (): array => static::ministryOptions())
                            ->native(false),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->inline(false),
                    ]),
                Section::make('Shortlisting')
                    ->description('A shortlisted applicant fills in their personal details on the application status page and uploads these documents. They cannot be accepted until everything is in.')
                    ->schema([
                        TagsInput::make('required_documents')
                            ->label('Documents to upload')
                            ->placeholder('Type a document and press Enter')
                            ->helperText('Applicants are asked for the documents listed here when they are shortlisted. Below, switch on "Shortlisted" for the stage where that happens.')
                            ->default(HiringWorkflow::DEFAULT_DOCUMENTS)
                            ->suggestions([...HiringWorkflow::DEFAULT_DOCUMENTS, 'Social security card', 'Driver\'s licence', 'Academic certificates', 'Marriage certificate', 'Work permit'])
                            ->reorderable()
                            ->live()
                            ->nestedRecursiveRules(['string', 'max:100']),
                        Textarea::make('document_instructions')
                            ->label('Instructions for the applicant')
                            ->helperText('Shown above the list of documents on the applicant\'s page. A change shows straight away, also to applicants already shortlisted.')
                            ->default(HiringWorkflow::DEFAULT_DOCUMENT_INSTRUCTIONS)
                            ->visible(fn (Get $get): bool => filled($get('required_documents')))
                            ->rows(5)
                            ->maxLength(3000),
                    ]),
                Section::make('Stages')
                    ->description('Changes apply to new applications. Applications already in progress keep the stages they started with.')
                    ->schema([
                        View::make('filament.applicants.workflow')
                            ->viewData(fn (Get $get): array => ['stages' => app(HiringWorkflowService::class)->diagram($get('steps') ?? [])]),
                        Repeater::make('steps')
                            ->hiddenLabel()
                            ->minItems(1)
                            ->maxItems(15)
                            ->defaultItems(1)
                            ->live()
                            ->partiallyRenderAfterActionsCalled(false) // the diagram above must redraw too
                            ->reorderableWithDragAndDrop()
                            ->reorderableWithButtons()
                            ->collapsible()
                            ->addActionLabel('Add stage')
                            ->itemLabel(fn (array $state): string => filled($state['name'] ?? null) ? $state['name'] : 'New stage')
                            ->schema(static::stageFields()),
                    ]),
            ])
            ->columns(1);
    }

    /** @return array<int, mixed> */
    private static function stageFields(): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 3])->schema([
                TextInput::make('name')
                    ->label('Stage name')
                    ->placeholder('e.g. Interview')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true),
                ToggleButtons::make('type')
                    ->label('Decided by')
                    ->options([
                        LeaveApprovalChain::TYPE_POSITION => 'Position',
                        LeaveApprovalChain::TYPE_EMPLOYEE => 'Person',
                        LeaveApprovalChain::TYPE_ROLE => 'Role',
                    ])
                    ->icons([
                        LeaveApprovalChain::TYPE_POSITION => Heroicon::Briefcase,
                        LeaveApprovalChain::TYPE_EMPLOYEE => Heroicon::User,
                        LeaveApprovalChain::TYPE_ROLE => Heroicon::UserGroup,
                    ])
                    ->inline()
                    ->default(LeaveApprovalChain::TYPE_POSITION)
                    ->required()
                    ->live(),
                Select::make('applicant_status')
                    ->label('Applicant sees')
                    ->helperText('Shown on the application status page during this stage.')
                    ->options(ApplicantStatus::stageOptions())
                    ->default(ApplicantStatus::Screening->value)
                    ->native(false)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
            ]),
            Toggle::make('is_shortlisted')
                ->label('Shortlisted: ask for personal details and documents when the applicant reaches this stage')
                ->live(),
            Grid::make(['default' => 1, 'md' => 3])
                ->visible(fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_POSITION)
                ->schema([
                    Select::make('position_id')
                        ->label('Position')
                        ->native(false)
                        ->searchable()
                        ->options(fn (): array => Position::all()->mapWithKeys(fn (Position $position): array => [$position->id => $position->getTranslation('name', 'en')])->all())
                        ->required()
                        ->live(),
                    Select::make('ministry_id')
                        ->label('In ministry / office')
                        ->placeholder('The job opening\'s own')
                        ->native(false)
                        ->searchable()
                        ->options(fn (): array => static::ministryOptions())
                        ->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('department_id', null);
                            $set('unit_id', null);
                        }),
                    Select::make('department_id')
                        ->label('Department')
                        ->placeholder('Whole ministry')
                        ->native(false)
                        ->visible(fn (Get $get): bool => filled($get('ministry_id')))
                        ->options(fn (Get $get): array => Department::where('ministry_id', $get('ministry_id'))->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->displayName()])->all())
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('unit_id', null)),
                    UnitResource::select()
                        ->placeholder('Whole department')
                        ->live(),
                ]),
            Select::make('employer_id')
                ->label('Person')
                ->visible(fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_EMPLOYEE)
                ->native(false)
                ->searchable()
                ->options(fn (): array => Employer::query()
                    ->whereDoesntHave('employmentStatus', fn ($query) => $query->where('code', 'terminated'))
                    ->with('position')
                    ->get()
                    ->mapWithKeys(fn (Employer $person): array => [$person->id => $person->getTranslation('full_name', 'en').($person->position ? ' — '.$person->position->getTranslation('name', 'en') : '')])
                    ->all())
                ->required()
                ->live(),
            Select::make('role_id')
                ->label('Role')
                ->visible(fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_ROLE)
                ->native(false)
                ->options(fn (): array => Role::where('guard_name', 'web')->orderBy('name')->get()->mapWithKeys(fn (Role $role): array => [$role->id => Str::headline($role->name)])->all())
                ->helperText('Decided by someone whose admin login has this role.')
                ->required()
                ->live(),
            ApprovalWorkflowResource::roleScopeSelect('job opening', fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_ROLE),
        ];
    }

    /** @return array<int, string> */
    private static function ministryOptions(): array
    {
        return Ministry::query()->hierarchyOrder()->get()->mapWithKeys(fn (Ministry $ministry): array => [$ministry->id => $ministry->displayName()])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('ministry'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('ministry.name')
                    ->label('Default for')
                    ->formatStateUsing(fn (HiringWorkflow $record): string => $record->ministry?->displayName() ?? 'All ministries')
                    ->placeholder('All ministries'),
                TextColumn::make('stages')
                    ->state(fn (HiringWorkflow $record): string => collect($record->steps)->pluck('name')->implode(' → '))
                    ->wrap(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHiringWorkflows::route('/'),
            'create' => Pages\CreateHiringWorkflow::route('/create'),
            'edit' => Pages\EditHiringWorkflow::route('/{record}/edit'),
        ];
    }
}
