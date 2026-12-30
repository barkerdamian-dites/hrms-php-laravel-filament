<?php

namespace App\Filament\Resources;

use App\Enums\ApplicationQuestionType;
use App\Enums\EmploymentType;
use App\Enums\JobPositionStatus;
use App\Filament\Resources\JobPositionResource\Pages;
use App\Models\Department;
use App\Models\HiringWorkflow;
use App\Models\JobPosition;
use App\Models\Ministry;
use App\Models\Position;
use App\Services\HiringWorkflowService;
use BackedEnum;
use Closure;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class JobPositionResource extends Resource
{
    protected static ?string $model = JobPosition::class;

    private const NO_WORKFLOW = 'Set up a hiring workflow first, under Recruitment → Hiring Workflows. Applications need one before they can be decided.';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Megaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Recruitment';

    protected static ?string $navigationLabel = 'Job Openings';

    protected static ?string $modelLabel = 'Job Opening';

    protected static ?string $pluralModelLabel = 'Job Openings';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Position')
                    ->icon(Heroicon::Briefcase)
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Grid::make(3)
                            ->schema([
                                Select::make('ministry_id')
                                    ->native(false)
                                    ->label('Ministry / Office')
                                    ->relationship('ministry', 'name', fn ($query) => $query->hierarchyOrder())
                                    ->getOptionLabelFromRecordUsing(fn (Ministry $record): string => $record->getTranslation('name', 'en'))
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set): void {
                                        $set('department_id', null);
                                        $set('unit_id', null);
                                    })
                                    ->helperText('The Governor\'s Office or the ministry the job is in.'),
                                Select::make('department_id')
                                    ->native(false)
                                    ->label('Department')
                                    ->relationship('department', 'name', fn ($query, Get $get) => $query->where('ministry_id', $get('ministry_id')))
                                    ->getOptionLabelFromRecordUsing(fn (Department $record): string => $record->getTranslation('name', 'en'))
                                    ->searchable()
                                    ->preload()
                                    ->disabled(fn (Get $get): bool => blank($get('ministry_id')))
                                    ->placeholder('None: directly under the ministry')
                                    ->helperText(fn (Get $get): string => blank($get('ministry_id')) ? 'Choose the ministry first.' : 'Leave empty for posts directly under the ministry or the Governor\'s Office.')
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('unit_id', null)),
                                UnitResource::select()
                                    ->dehydratedWhenHidden()
                                    ->helperText('Leave empty for posts that serve the whole department.'),
                                Select::make('position_id')
                                    ->native(false)
                                    ->label('Internal Position')
                                    ->relationship('position', 'name')
                                    ->getOptionLabelFromRecordUsing(fn (Position $record): string => $record->getTranslation('name', 'en'))
                                    ->searchable()
                                    ->preload()
                                    ->helperText('Used when a hired applicant is converted to an employee.'),
                                TextInput::make('location')
                                    ->maxLength(255),
                                Select::make('employment_type')
                                    ->native(false)
                                    ->options(EmploymentType::class)
                                    ->default(EmploymentType::FullTime)
                                    ->required(),
                                TextInput::make('salary_range')
                                    ->maxLength(255)
                                    ->placeholder('e.g. $1,200 - $1,800 / month'),
                                DatePicker::make('closes_at')
                                    ->native(false)
                                    ->label('Applications Close On')
                                    ->helperText('Leave empty to keep the opening until it is closed manually.'),
                            ]),
                    ]),
                Section::make('Advertisement')
                    ->description('Type the advert, upload it as a document, or do both.')
                    ->icon(Heroicon::DocumentText)
                    ->schema([
                        FileUpload::make('advert_files')
                            ->label('Advert documents')
                            ->helperText('PDF or Word (.docx), up to 10 MB each. Applicants can read them on the careers page or download them.')
                            ->disk(JobPosition::ADVERT_DISK)
                            ->directory('job-adverts')
                            ->visibility('private')
                            ->multiple()
                            ->maxFiles(5)
                            ->maxSize(10240)
                            ->acceptedFileTypes([
                                'application/pdf',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            ])
                            ->storeFileNamesIn('advert_file_names')
                            ->reorderable()
                            ->appendFiles()
                            ->downloadable()
                            ->live()
                            ->columnSpanFull(),
                        MarkdownEditor::make('description')
                            ->label('About the role')
                            ->required(fn (Get $get): bool => blank($get('advert_files')))
                            ->validationMessages(['required' => 'Type the advert or upload it as a document.'])
                            ->columnSpanFull(),
                        MarkdownEditor::make('requirements')
                            ->columnSpanFull(),
                    ]),
                Section::make('Application form')
                    ->description('Extra questions to answer when applying, on top of name, contact details and resume.')
                    ->icon(Heroicon::ClipboardDocumentList)
                    ->schema([
                        Toggle::make('has_application_form')
                            ->label('Applicants must fill in a form')
                            ->live(),
                        Repeater::make('application_questions')
                            ->label('Questions')
                            ->visible(fn (Get $get): bool => (bool) $get('has_application_form'))
                            ->schema([
                                Hidden::make('id'),
                                TextInput::make('label')
                                    ->label('Question')
                                    ->placeholder('e.g. Do you hold a valid driver\'s licence?')
                                    ->required()
                                    ->maxLength(500)
                                    ->live(onBlur: true)
                                    ->columnSpan(2),
                                Select::make('type')
                                    ->label('Answer type')
                                    ->native(false)
                                    ->options(ApplicationQuestionType::class)
                                    ->default(ApplicationQuestionType::ShortText->value)
                                    ->selectablePlaceholder(false)
                                    ->required()
                                    ->live(),
                                TagsInput::make('choices')
                                    ->label('Answers to choose from')
                                    ->placeholder('Type an answer and press Enter')
                                    ->visible(fn (Get $get): bool => static::questionType($get('type'))?->hasChoices() ?? false)
                                    ->required()
                                    ->rules(['array', 'min:2'])
                                    ->validationMessages(['min' => 'Add at least two answers to choose from.'])
                                    ->reorderable()
                                    ->columnSpanFull(),
                                TextInput::make('help')
                                    ->label('Hint shown under the question (optional)')
                                    ->maxLength(500)
                                    ->columnSpan(2),
                                Toggle::make('required')
                                    ->label('Must be answered')
                                    ->default(true)
                                    ->inline(false),
                            ])
                            ->columns(3)
                            ->itemLabel(fn (array $state): string => filled($state['label'] ?? null) ? $state['label'] : 'New question')
                            ->addActionLabel('Add question')
                            ->minItems(1)
                            ->maxItems(50)
                            ->reorderableWithButtons()
                            ->collapsible()
                            ->cloneable(),
                    ]),
                Section::make('Approval workflow')
                    ->description('The stages every application to this opening must pass before the candidate can be accepted.')
                    ->icon(Heroicon::ArrowsRightLeft)
                    ->schema([
                        Select::make('hiring_workflow_id')
                            ->label('Workflow')
                            ->placeholder(fn (Get $get): string => ($default = HiringWorkflow::defaultFor(static::id($get('ministry_id')))) ? "Default: {$default->name}" : 'No default is set up')
                            ->options(fn (): array => HiringWorkflow::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->helperText('Workflows are set up under Recruitment → Hiring Workflows.')
                            ->native(false)
                            ->live(),
                        View::make('filament.applicants.workflow')
                            ->visible(fn (Get $get): bool => static::workflowFor($get) !== null)
                            ->viewData(fn (Get $get): array => ['stages' => app(HiringWorkflowService::class)->diagram(static::workflowFor($get)?->steps ?? [], static::id($get('ministry_id')), static::id($get('department_id')))]),
                    ]),
                Section::make('Publishing')
                    ->icon(Heroicon::GlobeAlt)
                    ->schema([
                        Select::make('status')
                            ->native(false)
                            ->options(JobPositionStatus::class)
                            ->default(JobPositionStatus::Draft)
                            ->required()
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                $status = $value instanceof JobPositionStatus ? $value : JobPositionStatus::tryFrom((string) $value);

                                if ($status === JobPositionStatus::Published && static::workflowFor($get) === null) {
                                    $fail(static::NO_WORKFLOW);
                                }
                            })
                            ->helperText('Only published openings appear on the public careers page.'),
                    ]),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->description(fn (JobPosition $record): ?string => $record->location),
                TextColumn::make('ministry.name')
                    ->label('Ministry / Office')
                    ->formatStateUsing(fn (JobPosition $record): ?string => $record->ministry?->getTranslation('name', 'en'))
                    ->toggleable(),
                TextColumn::make('department.name')
                    ->label('Department')
                    ->formatStateUsing(fn (JobPosition $record): ?string => $record->department?->getTranslation('name', 'en'))
                    ->placeholder('—')
                    ->toggleable(),
                UnitResource::column()
                    ->toggleable(),
                TextColumn::make('employment_type')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('applicants_count')
                    ->label('Applicants')
                    ->counts('applicants')
                    ->sortable(),
                TextColumn::make('published_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('closes_at')
                    ->label('Closes')
                    ->date()
                    ->sortable()
                    ->color(fn (JobPosition $record): ?string => $record->closes_at?->isPast() && ! $record->closes_at->isToday() ? 'danger' : null),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_by')
                    ->label('Created By')
                    ->formatStateUsing(fn (JobPosition $record): ?string => $record->createdBy?->name)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(JobPositionStatus::labels())
                    ->native(false)
                    ->multiple(),
                SelectFilter::make('employment_type')
                    ->options(EmploymentType::labels())
                    ->native(false),
                SelectFilter::make('ministry_id')
                    ->label('Ministry / Office')
                    ->relationship('ministry', 'name', fn ($query) => $query->hierarchyOrder())
                    ->getOptionLabelFromRecordUsing(fn (Ministry $record): string => $record->getTranslation('name', 'en'))
                    ->native(false)
                    ->preload(),
                SelectFilter::make('department_id')
                    ->label('Department')
                    ->relationship('department', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Department $record): string => $record->getTranslation('name', 'en'))
                    ->native(false)
                    ->preload(),
                UnitResource::filter(),
            ])
            ->recordActions([
                static::publishAction(),
                static::closeAction(),
                static::viewOnCareersSiteAction(),
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function publishAction(): Action
    {
        return Action::make('publish')
            ->icon(Heroicon::RocketLaunch)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('The opening will be listed on the public careers page.')
            ->visible(fn (JobPosition $record): bool => $record->status !== JobPositionStatus::Published)
            ->authorize(fn (JobPosition $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->action(function (JobPosition $record): void {
                if (! $record->hiringWorkflow()) {
                    Notification::make()->title('Not published')->body(static::NO_WORKFLOW)->danger()->send();

                    return;
                }

                $record->publish();

                Notification::make()->title('Job opening published')->success()->send();
            });
    }

    public static function closeAction(): Action
    {
        return Action::make('close')
            ->icon(Heroicon::LockClosed)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('The opening will be removed from the careers page and stop accepting applications.')
            ->visible(fn (JobPosition $record): bool => $record->status === JobPositionStatus::Published)
            ->authorize(fn (JobPosition $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->action(function (JobPosition $record): void {
                $record->close();

                Notification::make()->title('Job opening closed')->success()->send();
            });
    }

    private static function id(mixed $value): ?int
    {
        return filled($value) ? (int) $value : null;
    }

    private static function workflowFor(Get $get): ?HiringWorkflow
    {
        return HiringWorkflow::resolve(static::id($get('hiring_workflow_id')), static::id($get('ministry_id')));
    }

    private static function questionType(ApplicationQuestionType|string|null $type): ?ApplicationQuestionType
    {
        return is_string($type) ? ApplicationQuestionType::tryFrom($type) : $type;
    }

    public static function viewOnCareersSiteAction(): Action
    {
        return Action::make('viewOnCareersSite')
            ->label(fn (JobPosition $record): string => $record->isOpenForApplications() ? 'View Ad' : 'Preview Ad')
            ->icon(Heroicon::ArrowTopRightOnSquare)
            ->color('gray')
            ->url(fn (JobPosition $record): string => route('careers.show', $record))
            ->openUrlInNewTab()
            ->visible(fn (JobPosition $record): bool => $record->isOpenForApplications() || (auth()->user()?->can('update', $record) ?? false));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJobPositions::route('/'),
            'create' => Pages\CreateJobPosition::route('/create'),
            'edit' => Pages\EditJobPosition::route('/{record}/edit'),
        ];
    }

    protected static bool $isGloballySearchable = true;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'location'];
    }
}
