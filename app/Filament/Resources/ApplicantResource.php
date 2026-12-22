<?php

namespace App\Filament\Resources;

use App\Enums\ApplicantStatus;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Filament\Resources\ApplicantResource\Pages;
use App\Models\Applicant;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\Ministry;
use App\Models\Position;
use BackedEnum;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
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
        $count = static::getModel()::where('status', ApplicantStatus::New)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Application')
                    ->icon(Heroicon::Identification)
                    ->schema([
                        Select::make('job_position_id')
                            ->native(false)
                            ->label('Job Opening')
                            ->relationship('jobPosition', 'title')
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
                        Grid::make(2)
                            ->schema([
                                Select::make('status')
                                    ->native(false)
                                    ->options(ApplicantStatus::class)
                                    ->default(ApplicantStatus::New)
                                    ->required(),
                                ToggleButtons::make('rating')
                                    ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
                                    ->inline()
                                    ->helperText('1 = weak fit, 5 = excellent fit.'),
                            ]),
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
                TextColumn::make('jobPosition.title')
                    ->label('Job Opening')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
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
                    static::previewResumeAction(),
                    static::downloadResumeAction(),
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

    public static function previewResumeAction(): Action
    {
        return Action::make('previewResume')
            ->label('Preview Resume')
            ->icon(Heroicon::Eye)
            ->color('gray')
            ->visible(fn (Applicant $record): bool => filled($record->resume_path))
            ->modalHeading(fn (Applicant $record): string => "{$record->full_name} — Resume")
            ->modalWidth('5xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (Applicant $record) => view('filament.applicants.resume-preview', [
                'exists' => $record->hasResume(),
                'isPdf' => str_ends_with(strtolower($record->resume_path), '.pdf'),
                'url' => $record->hasResume()
                    ? Storage::disk(Applicant::RESUME_DISK)->temporaryUrl($record->resume_path, now()->addMinutes(15))
                    : null,
            ]));
    }

    public static function downloadResumeAction(): Action
    {
        return Action::make('downloadResume')
            ->label('Download Resume')
            ->icon(Heroicon::ArrowDownTray)
            ->color('gray')
            ->visible(fn (Applicant $record): bool => filled($record->resume_path))
            ->action(function (Applicant $record): ?StreamedResponse {
                if (! $record->hasResume()) {
                    Notification::make()->title('Resume file not found')->danger()->send();

                    return null;
                }

                return Storage::disk(Applicant::RESUME_DISK)->download($record->resume_path, $record->resumeDownloadName());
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
            ->modalDescription('Creates an employee record from this applicant. The resume is copied to the employee\'s documents as a CV.')
            ->modalSubmitActionLabel('Create Employee')
            ->fillForm(fn (Applicant $record): array => [
                'email' => $record->email,
                'phone_number_1' => $record->phone,
                'ministry_id' => $record->jobPosition?->ministry_id ?? Ministry::governorOffice()->id,
                'department_id' => $record->jobPosition?->department_id,
                'position_id' => $record->jobPosition?->position_id,
                'hire_date' => today()->toDateString(),
                'marital_status' => MaritalStatus::Single->value,
            ])
            ->schema([
                Grid::make(2)
                    ->schema([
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
                            ->afterStateUpdated(fn (Set $set) => $set('department_id', null)),
                        Select::make('department_id')
                            ->label('Department')
                            ->native(false)
                            ->options(fn (Get $get): array => Department::where('ministry_id', $get('ministry_id'))->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->getTranslation('name', 'en')])->all())
                            ->searchable(),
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
        return ['first_name', 'last_name', 'email'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->full_name;
    }

    /** @return Builder<Applicant> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['jobPosition', 'employer']);
    }
}
