<?php

namespace App\Filament\Resources;

use App\Enums\ApplicantStatus;
use App\Enums\EmergencyContactRelation;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Filament\Resources\ApplicantResource\Pages;
use App\Models\Applicant;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\Ministry;
use App\Models\Position;
use App\Services\HiringWorkflowService;
use BackedEnum;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class ApplicantResource extends Resource
{
    protected static ?string $model = Applicant::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::UserPlus;

    protected static string|UnitEnum|null $navigationGroup = 'Recruitment';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $count = $user ? count(app(HiringWorkflowService::class)->awaitingIdsFor($user)) : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Approval workflow')
                    ->icon(Heroicon::ArrowsRightLeft)
                    ->visibleOn('edit')
                    ->schema([
                        View::make('filament.applicants.workflow-progress')
                            ->viewData(fn (Applicant $record): array => ['applicant' => $record]),
                    ]),
                Section::make('Personal details')
                    ->description('Filled in once shortlisted, for the employee record. Only people who manage applicants see these.')
                    ->icon(Heroicon::Star)
                    ->visible(fn (?Applicant $record): bool => $record?->details_requested_at !== null && (auth()->user()?->can('update', $record) ?? false))
                    ->schema([
                        View::make('filament.applicants.details')
                            ->viewData(fn (Applicant $record): array => ['applicant' => $record]),
                    ]),
                Section::make('Application')
                    ->icon(Heroicon::Identification)
                    ->schema([
                        TextInput::make('reference')
                            ->label('Application code')
                            ->helperText('The applicant uses this code and their last name to check their status on the careers site.')
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit')
                            ->columnSpanFull(),
                        Select::make('job_position_id')
                            ->native(false)
                            ->label('Job Opening')
                            ->relationship('jobPosition', 'title')
                            ->disabled(fn (?Applicant $record): bool => (bool) $record?->approvals->isNotEmpty())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->columnSpanFull(),
                        Grid::make(2)
                            ->schema([
                                TextInput::make('first_name')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('last_name')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('email')
                                    ->email()
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('phone')
                                    ->tel()
                                    ->maxLength(30),
                            ]),
                        FileUpload::make('resume_path')
                            ->label('Resume')
                            ->disk(Applicant::RESUME_DISK)
                            ->directory('resumes')
                            ->visibility('private')
                            ->acceptedFileTypes([
                                'application/pdf',
                                'application/msword',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            ])
                            ->maxSize(5120)
                            ->downloadable()
                            ->columnSpanFull(),
                        FileUpload::make('cover_letter_path')
                            ->label('Cover letter file')
                            ->disk(Applicant::RESUME_DISK)
                            ->directory('cover-letters')
                            ->visibility('private')
                            ->acceptedFileTypes([
                                'application/pdf',
                                'application/msword',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            ])
                            ->maxSize(5120)
                            ->downloadable()
                            ->columnSpanFull(),
                        Fieldset::make('Additional documents')
                            ->visible(fn (?Applicant $record): bool => $record?->hasAdditionalDocuments() ?? false)
                            ->columns(1)
                            ->columnSpanFull()
                            ->schema([
                                View::make('filament.applicants.documents')
                                    ->viewData(fn (Applicant $record): array => ['applicant' => $record]),
                            ]),
                        Textarea::make('cover_letter')
                            ->rows(6)
                            ->columnSpanFull(),
                    ]),
                Section::make('Application form')
                    ->description('The applicant\'s answers to this opening\'s questions.')
                    ->icon(Heroicon::ClipboardDocumentList)
                    ->visible(fn (?Applicant $record): bool => filled($record?->form_answers))
                    ->schema([
                        View::make('filament.applicants.form-answers'),
                    ]),
                Section::make('Evaluation')
                    ->icon(Heroicon::ClipboardDocumentCheck)
                    ->schema([
                        ToggleButtons::make('rating')
                            ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
                            ->inline()
                            ->helperText('1 = weak fit, 5 = excellent fit.'),
                        Textarea::make('notes')
                            ->label('Interview Notes')
                            ->rows(8)
                            ->placeholder('Screening call, interview feedback, references, salary expectations…')
                            ->columnSpanFull(),
                    ]),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('first_name')
                    ->label('Applicant')
                    ->formatStateUsing(fn (Applicant $record): string => $record->full_name)
                    ->description(fn (Applicant $record): string => $record->email)
                    ->searchable(['first_name', 'last_name', 'email'])
                    ->sortable(),
                TextColumn::make('reference')
                    ->label('Code')
                    ->copyable()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('jobPosition.title')
                    ->label('Job Opening')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('stage')
                    ->label('Waiting at')
                    ->state(fn (Applicant $record): ?string => $record->currentApproval()?->name)
                    ->placeholder('—'),
                TextColumn::make('details')
                    ->label('Details and documents')
                    ->badge()
                    ->state(fn (Applicant $record): ?string => match (true) {
                        $record->details_requested_at === null => null,
                        $record->outstandingDetails() === [] => 'Complete',
                        default => 'Waiting',
                    })
                    ->color(fn (?string $state): string => $state === 'Complete' ? 'success' : 'warning')
                    ->tooltip(fn (Applicant $record): ?string => $record->details_requested_at ? implode(', ', $record->outstandingDetails()) : null)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('rating')
                    ->formatStateUsing(fn (?int $state): string => $state ? str_repeat('★', $state).str_repeat('☆', 5 - $state) : '—')
                    ->color('warning')
                    ->sortable(),
                TextColumn::make('employer_id')
                    ->label('Employee')
                    ->formatStateUsing(fn (Applicant $record): ?string => $record->employer?->getTranslation('full_name', 'en'))
                    ->url(fn (Applicant $record): ?string => $record->employer_id ? EmployerResource::getUrl('edit', ['record' => $record->employer_id]) : null)
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Applied')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(ApplicantStatus::labels())
                    ->native(false)
                    ->multiple(),
                SelectFilter::make('job_position_id')
                    ->label('Job Opening')
                    ->relationship('jobPosition', 'title')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('rating')
                    ->label('Minimum Rating')
                    ->options([1 => '1+', 2 => '2+', 3 => '3+', 4 => '4+', 5 => '5'])
                    ->native(false)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('rating', '>=', $data['value'])
                        : $query),
                TernaryFilter::make('has_resume')
                    ->label('Resume')
                    ->trueLabel('With resume')
                    ->falseLabel('Without resume')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('resume_path'),
                        false: fn (Builder $query): Builder => $query->whereNull('resume_path'),
                    ),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('applied_from')->native(false),
                        DatePicker::make('applied_until')->native(false),
                    ])
                    ->query(function (Builder $query, array $data): void {
                        if ($data['applied_from'] ?? null) {
                            $query->whereDate('created_at', '>=', $data['applied_from']);
                        }
                        if ($data['applied_until'] ?? null) {
                            $query->whereDate('created_at', '<=', $data['applied_until']);
                        }
                    }),
            ])
            ->recordActions([
                Actions\ActionGroup::make([
                    static::approveAction(),
                    static::rejectAction(),
                    static::acceptAction(),
                    static::startWorkflowAction(),
                    static::previewResumeAction(),
                    static::downloadResumeAction(),
                    static::previewCoverLetterAction(),
                    static::downloadCoverLetterAction(),
                    static::additionalDocumentsAction(),
                    static::convertToEmployeeAction(),
                    Actions\EditAction::make(),
                    Actions\DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('id', 'desc');
    }

    /** Approve, reject, accept and start: whichever the application's place in its workflow allows. */
    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->label(fn (Applicant $record): string => 'Approve '.($record->currentApproval()?->name ?? ''))
            ->icon(Heroicon::CheckCircle)
            ->color('success')
            ->visible(fn (Applicant $record): bool => app(HiringWorkflowService::class)->canDecide($record, auth()->user()))
            ->modalHeading(fn (Applicant $record): string => "Approve {$record->full_name}: {$record->currentApproval()?->name}")
            ->modalContent(fn (Applicant $record) => view('filament.applicants.summary', ['applicant' => $record]))
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Approve')
            ->schema([Textarea::make('comment')->rows(2)])
            ->action(function (Applicant $record, array $data): void {
                app(HiringWorkflowService::class)->approve($record, auth()->user(), $data['comment'] ?? null);

                Notification::make()->title('Approved')
                    ->body($record->currentApproval() ? 'Next stage: '.$record->currentApproval()->name : 'Every stage has approved.'.($record->outstandingDetails() ? ' Still needed before the candidate can be accepted: '.implode(', ', $record->outstandingDetails()).'.' : ' The candidate can now be accepted.'))
                    ->success()->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->icon(Heroicon::XCircle)
            ->color('danger')
            ->visible(fn (Applicant $record): bool => app(HiringWorkflowService::class)->canReject($record, auth()->user()))
            ->modalHeading(fn (Applicant $record): string => "Reject {$record->full_name}")
            ->modalDescription('This ends the application. It cannot be undone, and the applicant will see "Not successful" on the status page. They are not shown the reason.')
            ->modalContent(fn (Applicant $record) => view('filament.applicants.summary', ['applicant' => $record]))
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Reject application')
            ->schema([Textarea::make('comment')->label('Reason for rejection')->required()->rows(3)])
            ->action(function (Applicant $record, array $data): void {
                app(HiringWorkflowService::class)->reject($record, auth()->user(), $data['comment']);

                Notification::make()->title('Application rejected')->success()->send();
            });
    }

    public static function acceptAction(): Action
    {
        return Action::make('accept')
            ->label('Accept candidate')
            ->icon(Heroicon::HandThumbUp)
            ->color('success')
            ->visible(fn (Applicant $record): bool => $record->status === ApplicantStatus::Approved)
            ->disabled(fn (Applicant $record): bool => $record->outstandingDetails() !== [])
            ->tooltip(fn (Applicant $record): ?string => ($outstanding = $record->outstandingDetails()) ? 'Still needed: '.implode(', ', $outstanding) : null)
            ->authorize(fn (Applicant $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->requiresConfirmation()
            ->modalHeading(fn (Applicant $record): string => "Accept {$record->full_name}?")
            ->modalDescription('Every stage has approved. The applicant will see "Successful" on the status page, and you can then convert them to an employee.')
            ->action(function (Applicant $record): void {
                app(HiringWorkflowService::class)->accept($record);

                Notification::make()->title('Candidate accepted')->success()->send();
            });
    }

    public static function startWorkflowAction(): Action
    {
        return Action::make('startWorkflow')
            ->label('Start workflow')
            ->icon(Heroicon::Play)
            ->visible(fn (Applicant $record): bool => $record->approvals->isEmpty() && ! $record->status->isFinal() && $record->jobPosition?->hiringWorkflow() !== null)
            ->authorize(fn (Applicant $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->requiresConfirmation()
            ->modalDescription(fn (Applicant $record): string => 'Stages: '.collect($record->jobPosition->hiringWorkflow()->steps)->pluck('name')->implode(' → '))
            ->action(function (Applicant $record): void {
                app(HiringWorkflowService::class)->start($record);

                Notification::make()->title('Workflow started')->success()->send();
            });
    }

    /** For applications already past, or without, a shortlisting stage. */
    public static function requestDetailsAction(): Action
    {
        return Action::make('requestDetails')
            ->label('Shortlist now')
            ->icon(Heroicon::Star)
            ->visible(fn (Applicant $record): bool => ! $record->details_requested_at && ! $record->status->isFinal())
            ->authorize(fn (Applicant $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->requiresConfirmation()
            ->modalDescription('The applicant can then fill in their personal details and hand in the required documents on the application status page. Let them know, because no email is sent.')
            ->action(function (Applicant $record): void {
                app(HiringWorkflowService::class)->requestDetails($record);

                Notification::make()->title('Applicant shortlisted')->success()->send();
            });
    }

    /** For an applicant who can't do it online, or to correct what they sent. */
    public static function enterDetailsAction(): Action
    {
        return Action::make('enterDetails')
            ->label(fn (Applicant $record): string => $record->details_submitted_at ? 'Edit personal details' : 'Enter personal details')
            ->icon(Heroicon::Identification)
            ->visible(fn (Applicant $record): bool => $record->canSupplyDetails())
            ->authorize(fn (Applicant $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->fillForm(fn (Applicant $record): array => $record->personal_details ?? [])
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('date_of_birth')->native(false)->required()->maxDate(now()->subYears(16)),
                    Select::make('genre')->label('Sex')->native(false)->options(Gender::labels())->required(),
                    Select::make('marital_status')->native(false)->options(MaritalStatus::labels())->required(),
                    TextInput::make('phone_number_2')->label('Second phone')->tel()->maxLength(20),
                ]),
                Repeater::make('emergency_contact')
                    ->label('Emergency contacts')
                    ->schema([
                        TextInput::make('name')->required()->maxLength(255),
                        Select::make('relation')->label('Relationship')->native(false)->options(EmergencyContactRelation::labels())->required(),
                        TextInput::make('phone')->tel()->required()->maxLength(20),
                    ])
                    ->columns(3)
                    ->minItems(1)
                    ->maxItems(3)
                    ->addActionLabel('Add contact'),
            ])
            ->action(function (Applicant $record, array $data): void {
                $record->saveDetails([...$data, 'emergency_contact' => array_values($data['emergency_contact'])]);

                Notification::make()->title('Personal details saved')->success()->send();
            });
    }

    public static function addDocumentAction(): Action
    {
        return Action::make('addDocument')
            ->label('Add a document')
            ->icon(Heroicon::DocumentPlus)
            ->visible(fn (Applicant $record): bool => $record->canSupplyDetails() && $record->outstandingDocuments() !== [])
            ->authorize(fn (Applicant $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->schema([
                Select::make('name')
                    ->label('Document')
                    ->native(false)
                    ->options(fn (Applicant $record): array => array_combine($record->outstandingDocuments(), $record->outstandingDocuments()))
                    ->required(),
                FileUpload::make('path')
                    ->label('File')
                    ->disk(Applicant::RESUME_DISK)
                    ->directory('applicant-documents')
                    ->visibility('private')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                    ->maxSize(5120)
                    ->required(),
            ])
            ->action(function (Applicant $record, array $data): void {
                $record->addDocument($data['name'], $data['path']);

                Notification::make()->title('Document added')->success()->send();
            });
    }

    public static function askAgainAction(): Action
    {
        return Action::make('askAgain')
            ->label('Ask for a document again')
            ->icon(Heroicon::ArrowUturnLeft)
            ->color('danger')
            ->visible(fn (Applicant $record): bool => $record->canSupplyDetails() && $record->documents->isNotEmpty())
            ->authorize(fn (Applicant $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->modalDescription('Deletes the file they sent, for example because it is unreadable or out of date. They can then send another on the application status page. Let them know, because no email is sent.')
            ->schema([
                Select::make('document_id')
                    ->label('Document')
                    ->native(false)
                    ->options(fn (Applicant $record): array => $record->documents->pluck('name', 'id')->all())
                    ->required(),
            ])
            ->modalSubmitActionLabel('Delete and ask again')
            ->action(function (Applicant $record, array $data): void {
                $record->documents()->findOrFail($data['document_id'])->delete();
                $record->unsetRelation('documents');

                Notification::make()->title('The applicant can send it again')->success()->send();
            });
    }

    public static function previewResumeAction(): Action
    {
        return static::previewDocumentAction('previewResume', 'resume', 'Resume');
    }

    public static function downloadResumeAction(): Action
    {
        return static::downloadDocumentAction('downloadResume', 'resume', 'Resume');
    }

    public static function previewCoverLetterAction(): Action
    {
        return static::previewDocumentAction('previewCoverLetter', 'cover-letter', 'Cover Letter');
    }

    public static function downloadCoverLetterAction(): Action
    {
        return static::downloadDocumentAction('downloadCoverLetter', 'cover-letter', 'Cover Letter');
    }

    public static function additionalDocumentsAction(): Action
    {
        return Action::make('additionalDocuments')
            ->label('Additional documents')
            ->icon(Heroicon::DocumentDuplicate)
            ->color('gray')
            ->visible(fn (Applicant $record): bool => $record->hasAdditionalDocuments())
            ->modalHeading(fn (Applicant $record): string => "{$record->full_name} — Additional documents")
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (Applicant $record) => view('filament.applicants.documents', ['applicant' => $record]));
    }

    private static function previewDocumentAction(string $name, string $document, string $label): Action
    {
        return Action::make($name)
            ->label("Preview {$label}")
            ->icon(Heroicon::Eye)
            ->color('gray')
            ->visible(fn (Applicant $record): bool => filled($record->documentPath($document)))
            ->modalHeading(fn (Applicant $record): string => "{$record->full_name} — {$label}")
            ->modalWidth('5xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (Applicant $record) => view('filament.applicants.document-preview', [
                'title' => $label,
                'exists' => $record->hasDocument($document),
                'fileUrl' => route('applicants.document', [$record, $document]),
                'viewUrl' => match (strtolower(pathinfo((string) $record->documentPath($document), PATHINFO_EXTENSION))) {
                    'pdf' => route('applicants.document', [$record, $document]),
                    'docx' => route('applicants.word-document', [$record, $document]),
                    default => null,
                },
            ]));
    }

    private static function downloadDocumentAction(string $name, string $document, string $label): Action
    {
        return Action::make($name)
            ->label("Download {$label}")
            ->icon(Heroicon::ArrowDownTray)
            ->color('gray')
            ->visible(fn (Applicant $record): bool => filled($record->documentPath($document)))
            ->action(function (Applicant $record) use ($document, $label): ?StreamedResponse {
                if (! $record->hasDocument($document)) {
                    Notification::make()->title("{$label} file not found")->danger()->send();

                    return null;
                }

                return Storage::disk(Applicant::RESUME_DISK)->download($record->documentPath($document), $record->documentDownloadName($document));
            });
    }

    public static function convertToEmployeeAction(): Action
    {
        return Action::make('convertToEmployee')
            ->label('Convert to Employee')
            ->icon(Heroicon::UserPlus)
            ->color('success')
            ->visible(fn (Applicant $record): bool => $record->canBeConvertedToEmployee())
            ->authorize(fn (): bool => auth()->user()?->can('create', Employer::class) ?? false)
            ->modalHeading(fn (Applicant $record): string => "Convert {$record->full_name} to an employee")
            ->modalDescription('Creates an employee record from this applicant. The resume and the documents they handed in are copied to the employee\'s documents.')
            ->modalSubmitActionLabel('Create Employee')
            ->fillForm(fn (Applicant $record): array => [
                'email' => $record->email,
                'phone_number_1' => $record->phone,
                'ministry_id' => $record->jobPosition?->ministry_id ?? Ministry::governorOffice()->id,
                'department_id' => $record->jobPosition?->department_id,
                'unit_id' => $record->jobPosition?->unit_id,
                'position_id' => $record->jobPosition?->position_id,
                'hire_date' => today()->toDateString(),
                ...collect($record->personal_details)->only(['genre', 'date_of_birth', 'marital_status', 'phone_number_2']),
            ])
            ->schema([
                Grid::make(2)
                    ->schema([
                        ...EmployerResource::identifierFields(),
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->rules([Rule::unique('employers', 'email')])
                            ->maxLength(255),
                        TextInput::make('phone_number_1')
                            ->label('Primary Phone')
                            ->tel()
                            ->required()
                            ->rules([Rule::unique('employers', 'phone_number_1')])
                            ->maxLength(20)
                            ->helperText('Include the country code, e.g. +964 7501234567.'),
                        TextInput::make('phone_number_2')
                            ->label('Second phone')
                            ->tel()
                            ->rules([Rule::unique('employers', 'phone_number_2')])
                            ->maxLength(20),
                        Select::make('genre')
                            ->label('Gender')
                            ->native(false)
                            ->options(Gender::labels())
                            ->required(),
                        DatePicker::make('date_of_birth')
                            ->native(false)
                            ->required()
                            ->maxDate(now()->subYears(16)),
                        Select::make('marital_status')
                            ->native(false)
                            ->options(MaritalStatus::labels())
                            ->required(),
                        DatePicker::make('hire_date')
                            ->native(false)
                            ->required(),
                        Select::make('ministry_id')
                            ->label('Ministry / Office')
                            ->native(false)
                            ->options(fn (): array => Ministry::query()->hierarchyOrder()->get()->mapWithKeys(fn (Ministry $ministry): array => [$ministry->id => $ministry->getTranslation('name', 'en')])->all())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('department_id', null);
                                $set('unit_id', null);
                            }),
                        Select::make('department_id')
                            ->label('Department')
                            ->native(false)
                            ->options(fn (Get $get): array => Department::where('ministry_id', $get('ministry_id'))->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->getTranslation('name', 'en')])->all())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('unit_id', null)),
                        UnitResource::select(),
                        Select::make('position_id')
                            ->label('Position')
                            ->native(false)
                            ->options(fn (): array => Position::all()->mapWithKeys(fn (Position $position): array => [$position->id => $position->getTranslation('name', 'en')])->all())
                            ->searchable(),
                        Select::make('employment_status_id')
                            ->label('Employment Status')
                            ->native(false)
                            ->options(fn (): array => EmploymentStatus::all()->mapWithKeys(fn (EmploymentStatus $status): array => [$status->id => $status->getTranslation('name', 'en')])->all())
                            ->searchable(),
                    ]),
            ])
            ->action(function (Applicant $record, array $data): void {
                $employer = $record->convertToEmployee($data);

                Notification::make()
                    ->title('Employee created')
                    ->body("{$record->full_name} is now an employee.")
                    ->success()
                    ->actions([
                        Action::make('openEmployee')
                            ->label('Open employee')
                            ->url(EmployerResource::getUrl('edit', ['record' => $employer])),
                    ])
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApplicants::route('/'),
            'create' => Pages\CreateApplicant::route('/create'),
            'edit' => Pages\EditApplicant::route('/{record}/edit'),
        ];
    }

    protected static bool $isGloballySearchable = true;

    protected static ?string $recordTitleAttribute = 'email';

    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'email', 'reference'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->full_name;
    }

    /** @return Builder<Applicant> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['jobPosition', 'employer', 'approvals', 'documents']);
    }
}
