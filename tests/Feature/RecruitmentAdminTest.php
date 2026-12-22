<?php

use App\Enums\ApplicantStatus;
use App\Enums\DocumentType;
use App\Enums\JobPositionStatus;
use App\Filament\Resources\ApplicantResource\Pages\EditApplicant;
use App\Filament\Resources\ApplicantResource\Pages\ListApplicants;
use App\Filament\Resources\JobPositionResource\Pages\CreateJobPosition;
use App\Filament\Resources\JobPositionResource\Pages\EditJobPosition;
use App\Filament\Resources\JobPositionResource\Pages\ListJobPositions;
use App\Models\Applicant;
use App\Models\Department;
use App\Models\Employer;
use App\Models\HiringWorkflow;
use App\Models\JobPosition;
use App\Models\Ministry;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    /** @var TestCase $this */
    Storage::fake(Applicant::RESUME_DISK);
    Storage::fake('public');

    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));

    $this->actingAs($admin);
});

it('lists job positions', function () {
    $jobPositions = JobPosition::factory()->count(3)->create();

    Livewire::test(ListJobPositions::class)
        ->assertCanSeeTableRecords($jobPositions);
});

it('creates a published job position and stamps the publish date', function () {
    HiringWorkflow::factory()->create();

    Livewire::test(CreateJobPosition::class)
        ->fillForm([
            'title' => 'HR Generalist',
            'ministry_id' => Ministry::governorOffice()->id,
            'location' => 'Erbil',
            'employment_type' => 'full_time',
            'description' => 'Support the HR team.',
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $jobPosition = JobPosition::sole();

    expect($jobPosition)
        ->slug->toBe('hr-generalist')
        ->status->toBe(JobPositionStatus::Published)
        ->published_at->not->toBeNull();
});

it('publishes and closes a job position from the table', function () {
    HiringWorkflow::factory()->create();
    $jobPosition = JobPosition::factory()->create();

    Livewire::test(ListJobPositions::class)
        ->callAction(TestAction::make('publish')->table($jobPosition))
        ->assertNotified();

    expect($jobPosition->refresh()->status)->toBe(JobPositionStatus::Published)
        ->and($jobPosition->published_at)->not->toBeNull();

    Livewire::test(ListJobPositions::class)
        ->callAction(TestAction::make('close')->table($jobPosition))
        ->assertNotified();

    expect($jobPosition->refresh()->status)->toBe(JobPositionStatus::Closed);
});

it('filters applicants by status', function () {
    $new = Applicant::factory()->create();
    $hired = Applicant::factory()->hired()->create();

    Livewire::test(ListApplicants::class)
        ->filterTable('status', [ApplicantStatus::Hired->value])
        ->assertCanSeeTableRecords([$hired])
        ->assertCanNotSeeTableRecords([$new]);
});

it('saves interview notes and rating', function () {
    $applicant = Applicant::factory()->create();

    Livewire::test(EditApplicant::class, ['record' => $applicant->id])
        ->fillForm([
            'rating' => 4,
            'notes' => 'Strong communicator.',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($applicant->refresh())
        ->rating->toBe(4)
        ->notes->toBe('Strong communicator.');
});

it('downloads an applicant resume', function () {
    Storage::disk(Applicant::RESUME_DISK)->put('resumes/cv.pdf', 'pdf-content');
    $applicant = Applicant::factory()->create(['resume_path' => 'resumes/cv.pdf']);

    Livewire::test(ListApplicants::class)
        ->callAction(TestAction::make('downloadResume')->table($applicant))
        ->assertFileDownloaded($applicant->documentDownloadName('resume'));
});

it('only offers conversion for hired applicants', function () {
    $screening = Applicant::factory()->create(['status' => ApplicantStatus::Screening]);
    $hired = Applicant::factory()->hired()->create();

    Livewire::test(ListApplicants::class)
        ->assertActionHidden(TestAction::make('convertToEmployee')->table($screening))
        ->assertActionVisible(TestAction::make('convertToEmployee')->table($hired));
});

it('converts a hired applicant into an employee with their resume as a CV', function () {
    Storage::disk(Applicant::RESUME_DISK)->put('resumes/cv.pdf', 'pdf-content');
    $applicant = Applicant::factory()->hired()->create([
        'first_name' => 'Lana',
        'last_name' => 'Aziz',
        'email' => 'lana@example.com',
        'phone' => '+964 7501234567',
        'resume_path' => 'resumes/cv.pdf',
    ]);

    Livewire::test(ListApplicants::class)
        ->callAction(TestAction::make('convertToEmployee')->table($applicant), [
            'genre' => 'female',
            'date_of_birth' => '1995-04-12',
            'marital_status' => 'single',
            'hire_date' => '2026-12-16',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $employer = Employer::sole();

    expect($employer)
        ->getTranslation('full_name', 'en')->toBe('Lana Aziz')
        ->email->toBe('lana@example.com')
        ->phone_number_1->toBe('+964 7501234567')
        ->and($applicant->refresh()->employer_id)->toBe($employer->id)
        ->and($applicant->canBeConvertedToEmployee())->toBeFalse();

    $document = $employer->documents()->sole();

    expect($document->document_type)->toBe(DocumentType::Cv->value);
    Storage::disk('public')->assertExists($document->file_path);
});

it('rejects conversion when the email or phone already belongs to an employee', function () {
    $employeeData = [
        'genre' => 'male',
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'hire_date' => '2026-12-16',
    ];

    $first = Applicant::factory()->hired()->create(['email' => 'taken@example.com', 'phone' => '+964 7500000001']);
    $first->convertToEmployee([...$employeeData, 'email' => $first->email, 'phone_number_1' => $first->phone]);

    $second = Applicant::factory()->hired()->create(['email' => 'taken@example.com', 'phone' => '+964 7500000001']);

    Livewire::test(ListApplicants::class)
        ->callAction(TestAction::make('convertToEmployee')->table($second), $employeeData)
        ->assertHasFormErrors(['email' => 'unique', 'phone_number_1' => 'unique']);

    expect(Employer::count())->toBe(1)
        ->and($second->refresh()->employer_id)->toBeNull();
});

it('creates an opening directly under a ministry or the Governor\'s Office, or in one of its departments', function (bool $governorOffice, bool $inDepartment) {
    $ministry = $governorOffice ? Ministry::governorOffice() : Ministry::factory()->create();
    $department = $inDepartment ? Department::factory()->for($ministry)->create() : null;

    Livewire::test(CreateJobPosition::class)
        ->fillForm(['ministry_id' => $ministry->id])
        ->fillForm([
            'title' => 'Permanent Secretary',
            'department_id' => $department?->id,
            'employment_type' => 'full_time',
            'description' => 'Lead the ministry.',
            'status' => 'draft',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(JobPosition::sole())->ministry_id->toBe($ministry->id)->department_id->toBe($department?->id);
})->with([
    'ministry' => [false, false],
    'ministry department' => [false, true],
    'Governor\'s Office' => [true, false],
    'Governor\'s Office department' => [true, true],
]);

it('requires a ministry and only accepts its own departments', function () {
    Livewire::test(CreateJobPosition::class)
        ->fillForm(['title' => 'Clerk', 'description' => 'Filing.'])
        ->call('create')
        ->assertHasFormErrors(['ministry_id' => 'required']);

    Livewire::test(CreateJobPosition::class)
        ->fillForm(['ministry_id' => Ministry::factory()->create()->id])
        ->fillForm(['title' => 'Clerk', 'description' => 'Filing.', 'department_id' => Department::factory()->create()->id])
        ->call('create')
        ->assertHasFormErrors(['department_id']);
});

it('keeps an opening in the same ministry as its department, even when the department moves', function () {
    $department = Department::factory()->create();
    $opening = JobPosition::factory()->create(['department_id' => $department->id]);
    $newMinistry = Ministry::factory()->create();

    expect($opening->ministry_id)->toBe($department->ministry_id);

    $department->moveToMinistry($newMinistry);

    expect($opening->fresh()->ministry_id)->toBe($newMinistry->id);
});

it('prefills the opening\'s ministry when hiring for a post with no department', function () {
    $ministry = Ministry::factory()->create();
    $applicant = Applicant::factory()->hired()->create([
        'job_position_id' => JobPosition::factory()->create(['ministry_id' => $ministry->id])->id,
    ]);

    Livewire::test(ListApplicants::class)
        ->mountAction(TestAction::make('convertToEmployee')->table($applicant))
        ->assertSchemaStateSet(['ministry_id' => $ministry->id, 'department_id' => null]);
});

/** @param  array<string, mixed>  $overrides */
function openingFormData(array $overrides = []): array
{
    return [
        'title' => 'Clerk',
        'ministry_id' => Ministry::governorOffice()->id,
        'employment_type' => 'full_time',
        'status' => 'draft',
        ...$overrides,
    ];
}

it('accepts an uploaded advert instead of typed text', function () {
    Livewire::test(CreateJobPosition::class)
        ->fillForm(openingFormData())
        ->call('create')
        ->assertHasFormErrors(['description' => 'required']);

    Livewire::test(CreateJobPosition::class)
        ->fillForm(openingFormData(['advert_files' => [UploadedFile::fake()->create('Clerk advert.pdf', 50, 'application/pdf')]]))
        ->call('create')
        ->assertHasNoFormErrors();

    $document = JobPosition::sole()->advertDocuments()[0];

    expect($document)->name->toBe('Clerk advert.pdf')->is_pdf->toBeTrue();
});

it('only accepts PDF and Word adverts', function () {
    Livewire::test(CreateJobPosition::class)
        ->fillForm(openingFormData(['advert_files' => [UploadedFile::fake()->create('advert.html', 5, 'text/html')]]))
        ->call('create')
        ->assertHasFormErrors(['advert_files']);
});

it('deletes advert files that are removed from an opening', function () {
    $disk = Storage::disk(JobPosition::ADVERT_DISK);
    $disk->put('job-adverts/a.pdf', 'a');
    $disk->put('job-adverts/b.pdf', 'b');
    $opening = JobPosition::factory()->create(['advert_files' => ['job-adverts/a.pdf', 'job-adverts/b.pdf']]);

    $opening->update(['advert_files' => ['job-adverts/b.pdf']]);
    $disk->assertMissing('job-adverts/a.pdf')->assertExists('job-adverts/b.pdf');

    $opening->delete();
    $disk->assertMissing('job-adverts/b.pdf');
});

it('builds an application form and keeps question ids when it is edited', function () {
    $question = ['label' => 'Own transport?', 'type' => 'yes_no', 'required' => true];

    Livewire::test(CreateJobPosition::class)
        ->fillForm(openingFormData(['description' => 'Text', 'has_application_form' => true, 'application_questions' => []]))
        ->call('create')
        ->assertHasFormErrors(['application_questions']);

    Livewire::test(CreateJobPosition::class)
        ->fillForm(openingFormData(['description' => 'Text', 'has_application_form' => true, 'application_questions' => [$question]]))
        ->call('create')
        ->assertHasNoFormErrors();

    $opening = JobPosition::sole();
    $id = $opening->formQuestions()[0]['id'];

    expect($id)->not->toBeEmpty();

    Livewire::test(EditJobPosition::class, ['record' => $opening->getRouteKey()])
        ->fillForm(['title' => 'Senior Clerk'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($opening->refresh()->formQuestions()[0]['id'])->toBe($id);
});

it('lets an admin preview a draft and read an applicant\'s answers', function () {
    $draft = JobPosition::factory()->create();
    $this->withoutVite()->get(route('careers.show', $draft))->assertOk()->assertSee('Preview.');

    $applicant = Applicant::factory()->create(['form_answers' => [
        ['question' => 'Own transport?', 'type' => 'yes_no', 'answer' => 'Yes'],
        ['question' => 'When can you start?', 'type' => 'date', 'answer' => '2027-02-01'],
    ]]);

    Livewire::test(EditApplicant::class, ['record' => $applicant->getRouteKey()])
        ->assertSee(['Own transport?', '1 February 2027']);
});

it('previews Word resumes and cover letters', function () {
    $disk = Storage::disk(Applicant::RESUME_DISK);
    $disk->put('resumes/cv.docx', 'word');
    $disk->put('cover-letters/letter.pdf', 'pdf');
    $applicant = Applicant::factory()->create(['resume_path' => 'resumes/cv.docx', 'cover_letter_path' => 'cover-letters/letter.pdf']);

    $this->withoutVite()->get(route('applicants.word-document', [$applicant, 'resume']))
        ->assertOk()
        ->assertSee(route('applicants.document', [$applicant, 'resume']));
    $this->get(route('applicants.document', [$applicant, 'cover-letter']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('applicants.word-document', [$applicant, 'cover-letter']))->assertNotFound();

    Livewire::test(EditApplicant::class, ['record' => $applicant->getRouteKey()])
        ->assertActionVisible('previewCoverLetter')
        ->mountAction('previewResume')
        ->assertActionMounted('previewResume');
});

it('hides applicant files from admins without permission', function () {
    Storage::disk(Applicant::RESUME_DISK)->put('resumes/cv.docx', 'word');
    $applicant = Applicant::factory()->create(['resume_path' => 'resumes/cv.docx']);

    $this->actingAs(User::factory()->create())->get(route('applicants.document', [$applicant, 'resume']))->assertNotFound();
});
