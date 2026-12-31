<?php

use App\Enums\ApplicantStatus;
use App\Filament\Resources\ApplicantResource\Pages\EditApplicant;
use App\Filament\Resources\ApplicantResource\Pages\ListApplicants;
use App\Filament\Resources\HiringWorkflowResource\Pages\EditHiringWorkflow;
use App\Models\Applicant;
use App\Models\Employer;
use App\Models\HiringWorkflow;
use App\Models\JobPosition;
use App\Models\User;
use App\Services\HiringWorkflowService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

const POLICE_CERTIFICATE = 'Police certificate of character';

beforeEach(function () {
    Storage::fake(Applicant::RESUME_DISK);
    Storage::fake('public');

    $this->service = app(HiringWorkflowService::class);
    $role = Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole($role);

    $stage = fn (string $name, string $status): array => ['name' => $name, 'applicant_status' => $status, 'type' => 'role', 'role_id' => $role->id];
    $this->workflow = HiringWorkflow::factory()->create([
        'required_documents' => [POLICE_CERTIFICATE, 'Passport'],
        'steps' => [$stage('Screening', 'screening'), [...$stage('Interview', 'interview'), 'is_shortlisted' => true], $stage('Sign-off', 'offer')],
    ]);
    $this->applicant = Applicant::factory()->create([
        'job_position_id' => JobPosition::factory()->published()->create()->id,
        'last_name' => 'Webster',
        'phone' => '+1 264 497 1234',
    ]);
});

function shortlist(): void
{
    test()->service->approve(test()->applicant, test()->admin);
}

function checkApplicationStatus(): TestResponse
{
    return test()->post(route('careers.check-status'), ['last_name' => 'Webster', 'code' => test()->applicant->reference])->assertOk();
}

/** @return array<string, mixed> */
function submittedDetails(array $overrides = []): array
{
    return [
        'date_of_birth' => '1995-04-12',
        'genre' => 'female',
        'marital_status' => 'married',
        'emergency_contact' => [
            ['name' => 'Rose Webster', 'phone' => '+1 264 497 0000', 'relation' => 'parent'],
            ['name' => '', 'phone' => '', 'relation' => ''],
        ],
        ...$overrides,
    ];
}

it('opens the details form only once the applicant is shortlisted', function () {
    checkApplicationStatus()->assertDontSee('shortlisted');
    $this->get(route('careers.details'))->assertRedirect(route('careers.status'));
    $this->post(route('careers.store-details'), submittedDetails())->assertRedirect(route('careers.status'));
    expect($this->applicant->fresh()->personal_details)->toBeNull();

    shortlist();
    checkApplicationStatus()->assertSee(['You have been shortlisted', 'Personal details', POLICE_CERTIFICATE]);
    $this->get(route('careers.details'))->assertOk()->assertSee(['Date of birth', 'Marital status', POLICE_CERTIFICATE, 'required, can follow later']);
});

it('keeps the form closed to anyone who has not given the name and code, and after an hour', function () {
    shortlist();
    $this->get(route('careers.details'))->assertRedirect(route('careers.status'));

    checkApplicationStatus();
    $this->travel(61)->minutes();
    $this->get(route('careers.details'))->assertRedirect(route('careers.status'));
});

it('takes the details first and the documents later, and locks what was sent', function () {
    shortlist();
    checkApplicationStatus();
    $this->post(route('careers.store-details'), submittedDetails())->assertSessionHasNoErrors()->assertRedirect(route('careers.details'));

    expect($this->applicant->fresh())
        ->personal_details->toMatchArray(['date_of_birth' => '1995-04-12', 'genre' => 'female', 'emergency_contact' => [['name' => 'Rose Webster', 'phone' => '+1 264 497 0000', 'relation' => 'parent']]])
        ->outstandingDetails()->toBe([POLICE_CERTIFICATE, 'Passport']);

    // Nothing they entered is shown back.
    $this->get(route('careers.details'))->assertOk()->assertDontSee(['1995-04-12', 'Rose Webster', 'Date of birth']);

    $this->post(route('careers.store-details'), ['documents' => [0 => UploadedFile::fake()->create('police.pdf', 100, 'application/pdf')], 'date_of_birth' => '1980-01-01'])->assertSessionHasNoErrors();
    expect($this->applicant->fresh())->outstandingDetails()->toBe(['Passport'])->personal_details->date_of_birth->toBe('1995-04-12');

    // A form left open can't replace the certificate or file it under another name.
    $this->post(route('careers.store-details'), ['documents' => [0 => UploadedFile::fake()->create('other.pdf', 100, 'application/pdf')]])->assertSessionHasErrors('documents');

    $this->post(route('careers.store-details'), ['documents' => [1 => UploadedFile::fake()->image('passport.jpg')]])->assertSessionHasNoErrors();
    expect($this->applicant->fresh()->outstandingDetails())->toBe([]);
    $this->get(route('careers.details'))->assertSee('We have everything we need');
});

it('validates the details and documents', function (array $overrides, string $field) {
    shortlist();
    checkApplicationStatus();
    $this->post(route('careers.store-details'), submittedDetails($overrides))->assertSessionHasErrors($field);
    expect($this->applicant->fresh()->details_submitted_at)->toBeNull();
})->with([
    'missing birth date' => [['date_of_birth' => ''], 'date_of_birth'],
    'too young' => [['date_of_birth' => '2020-01-01'], 'date_of_birth'],
    'unknown sex' => [['genre' => 'x'], 'genre'],
    'no emergency contact' => [['emergency_contact' => [['name' => '', 'phone' => '', 'relation' => '']]], 'emergency_contact.0.name'],
    'half a second contact' => [['emergency_contact' => [['name' => 'A', 'phone' => '1', 'relation' => 'parent'], ['name' => 'B']]], 'emergency_contact.1.phone'],
    'wrong file type' => [['documents' => [UploadedFile::fake()->create('police.html', 10, 'text/html')]], 'documents.0'],
]);

it('stores personal details encrypted and out of the activity log', function () {
    shortlist();
    $this->applicant->saveDetails(submittedDetails());

    expect(DB::table('applicants')->value('personal_details'))->not->toContain('1995-04-12')
        ->and($this->applicant->fresh()->toArray())->not->toHaveKey('personal_details')
        ->and(Activity::all()->toJson())->not->toContain('1995-04-12')->not->toContain('Rose Webster');
});

it('cannot accept a candidate until the details and every document are in', function () {
    $this->actingAs($this->admin);
    foreach (range(1, 3) as $stage) {
        $this->service->approve($this->applicant, $this->admin);
    }
    $this->applicant->saveDetails(submittedDetails());
    $this->applicant->addDocument('Passport', 'applicant-documents/passport.pdf');

    $page = Livewire::test(EditApplicant::class, ['record' => $this->applicant->id])->assertActionDisabled('accept')->assertSee(POLICE_CERTIFICATE);
    expect(fn () => $this->service->accept($this->applicant))->toThrow(LogicException::class, POLICE_CERTIFICATE)
        ->and($this->applicant->fresh()->status)->toBe(ApplicantStatus::Approved);

    $page->callAction('addDocument', ['name' => POLICE_CERTIFICATE, 'path' => UploadedFile::fake()->create('police.pdf', 100, 'application/pdf')])
        ->assertHasNoActionErrors()
        ->assertActionEnabled('accept')
        ->callAction('accept');
    expect($this->applicant->fresh()->status)->toBe(ApplicantStatus::Hired);
});

it('lets HR delete an unusable document and ask for it again', function () {
    $this->actingAs($this->admin);
    shortlist();
    Storage::disk(Applicant::RESUME_DISK)->put('applicant-documents/police.pdf', 'pdf');
    $this->applicant->addDocument(POLICE_CERTIFICATE, 'applicant-documents/police.pdf');

    Livewire::test(EditApplicant::class, ['record' => $this->applicant->id])
        ->callAction('askAgain', ['document_id' => $this->applicant->documents->sole()->id])
        ->assertHasNoActionErrors();

    expect($this->applicant->fresh()->outstandingDocuments())->toContain(POLICE_CERTIFICATE);
    Storage::disk(Applicant::RESUME_DISK)->assertMissing('applicant-documents/police.pdf');
});

it('asks for the details after the last stage when no stage is marked as shortlisted, or when HR shortlists by hand', function () {
    $this->workflow->update(['steps' => array_map(fn (array $step): array => [...$step, 'is_shortlisted' => false], $this->workflow->steps)]);
    $applicant = Applicant::factory()->create(['job_position_id' => $this->applicant->job_position_id]);
    foreach (range(1, 2) as $stage) {
        $this->service->approve($applicant, $this->admin);
    }
    expect($applicant->canSupplyDetails())->toBeFalse();
    $this->service->approve($applicant, $this->admin);
    expect($applicant->canSupplyDetails())->toBeTrue();

    $this->actingAs($this->admin);
    Livewire::test(EditApplicant::class, ['record' => $this->applicant->id])->callAction('requestDetails');
    expect($this->applicant->fresh())->canSupplyDetails()->toBeTrue()->required_documents->toBe([POLICE_CERTIFICATE, 'Passport']);
});

it('closes the form when the application is rejected', function () {
    shortlist();
    checkApplicationStatus();
    $this->service->reject($this->applicant, $this->admin, 'No');
    $this->get(route('careers.details'))->assertRedirect(route('careers.status'));
});

it('shows documents only to people who can see the application', function () {
    shortlist();
    Storage::disk(Applicant::RESUME_DISK)->put('applicant-documents/police.pdf', 'pdf');
    $this->applicant->addDocument(POLICE_CERTIFICATE, 'applicant-documents/police.pdf');
    $url = route('applicants.supporting-document', [$this->applicant, $this->applicant->documents->sole()]);

    $this->get($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $other = Applicant::factory()->create();
    $this->get(route('applicants.supporting-document', [$other, $this->applicant->documents->sole()]))->assertNotFound();
});

it('carries the details and documents over to the employee', function () {
    $this->actingAs($this->admin);
    Storage::disk(Applicant::RESUME_DISK)->put('applicant-documents/police.pdf', 'pdf');
    Storage::disk(Applicant::RESUME_DISK)->put('applicant-documents/passport.jpg', 'jpg');
    foreach (range(1, 3) as $stage) {
        $this->service->approve($this->applicant, $this->admin);
    }
    $this->applicant->saveDetails(submittedDetails(['phone_number_2' => '+1 264 497 5555', 'emergency_contact' => [['name' => 'Rose Webster', 'phone' => '+1 264 497 0000', 'relation' => 'parent']]]));
    $this->applicant->addDocument(POLICE_CERTIFICATE, 'applicant-documents/police.pdf');
    $this->applicant->addDocument('Passport', 'applicant-documents/passport.jpg');
    $this->service->accept($this->applicant);

    Livewire::test(ListApplicants::class)->callAction(TestAction::make('convertToEmployee')->table($this->applicant))->assertHasNoFormErrors();

    $employee = Employer::sole();
    expect($employee->date_of_birth->toDateString())->toBe('1995-04-12')
        ->and($employee->genre->value)->toBe('female')
        ->and($employee->marital_status->value)->toBe('married')
        ->and($employee->phone_number_2)->toBe('+1 264 497 5555')
        ->and($employee->emergency_contact[0]['name'])->toBe('Rose Webster')
        ->and($employee->documents()->pluck('document_type')->sort()->values()->all())->toBe(['Certificate', 'Passport']);
});

it('shows the workflow\'s own instructions and the documents to upload once shortlisted', function () {
    $this->workflow->update(['document_instructions' => 'Bring <b>certified</b> copies to the HR office too.']);
    checkApplicationStatus()->assertDontSee('certified');

    shortlist();
    checkApplicationStatus()->assertSee(['Additional documents to upload', 'Bring <b>certified</b> copies', POLICE_CERTIFICATE, 'Passport', 'upload documents'])->assertDontSee('(received)');
    $this->get(route('careers.details'))->assertSee(['Additional documents', 'Bring <b>certified</b> copies']);

    $this->applicant->addDocument('Passport', 'applicant-documents/passport.pdf');
    checkApplicationStatus()->assertSee('(received)');
    $this->get(route('careers.details'))->assertSee('Already received: Passport');
});

it('asks for the documents the workflow lists when the applicant is shortlisted, and keeps them after that', function () {
    $this->workflow->update(['required_documents' => ['Passport', 'Birth certificate']]);
    shortlist();
    expect($this->applicant->fresh()->outstandingDocuments())->toBe(['Passport', 'Birth certificate']);

    $this->workflow->update(['required_documents' => ['Work permit']]);
    $this->service->approve($this->applicant, $this->admin);
    expect($this->applicant->fresh()->required_documents)->toBe(['Passport', 'Birth certificate']);
});

it('lets HR change the documents and the instructions on the workflow', function () {
    $this->actingAs($this->admin);

    Livewire::test(EditHiringWorkflow::class, ['record' => $this->workflow->id])
        ->assertSchemaStateSet(['document_instructions' => HiringWorkflow::DEFAULT_DOCUMENT_INSTRUCTIONS])
        ->fillForm(['required_documents' => ['Passport', 'Birth certificate'], 'document_instructions' => 'Colour scans only.'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->workflow->fresh())->required_documents->toBe(['Passport', 'Birth certificate'])->document_instructions->toBe('Colour scans only.');
});

it('shows the additional documents with the application', function () {
    $this->actingAs($this->admin);
    Livewire::test(EditApplicant::class, ['record' => $this->applicant->id])->assertDontSee('Additional documents')->assertActionHidden('additionalDocuments');

    shortlist();
    Storage::disk(Applicant::RESUME_DISK)->put('applicant-documents/passport.pdf', 'pdf');
    $this->applicant->addDocument('Passport', 'applicant-documents/passport.pdf');
    $url = route('applicants.supporting-document', [$this->applicant, $this->applicant->documents->sole()]);

    Livewire::test(EditApplicant::class, ['record' => $this->applicant->id])
        ->assertSee(['Additional documents', 'Received', 'Waiting'])
        ->assertSee($url)
        ->assertActionVisible('additionalDocuments');
    Livewire::test(ListApplicants::class)
        ->mountAction(TestAction::make('approve')->table($this->applicant))
        ->assertMountedActionModalSee('Open passport')
        ->assertMountedActionModalSeeHtml($url);
});

it('lets the approver of the current stage open the additional documents, and nobody else', function () {
    [$approver, $colleague] = array_map(fn (string $name): Employer => Employer::create([
        'full_name' => ['en' => $name], 'genre' => 'male', 'email' => "{$name}@example.com", 'phone_number_1' => "+1 264 {$name}",
        'date_of_birth' => '1980-01-01', 'marital_status' => 'single', 'emergency_contact' => [], 'hire_date' => '2020-01-01',
        'ministry_id' => $this->applicant->jobPosition->ministry_id,
    ]), ['approver', 'colleague']);
    $steps = $this->workflow->steps;
    $steps[1] = ['name' => 'Interview', 'applicant_status' => 'interview', 'type' => 'employee', 'employer_id' => $approver->id, 'is_shortlisted' => true];
    $this->workflow->update(['steps' => $steps]);
    $applicant = Applicant::factory()->create(['job_position_id' => $this->applicant->job_position_id]);
    $this->service->approve($applicant, $this->admin);
    Storage::disk(Applicant::RESUME_DISK)->put('applicant-documents/passport.pdf', 'pdf');
    $applicant->addDocument('Passport', 'applicant-documents/passport.pdf');
    $url = route('applicants.supporting-document', [$applicant, $applicant->documents->sole()]);

    $this->actingAs($colleague, 'employer')->get($url)->assertNotFound();
    $this->actingAs($approver, 'employer')->get($url)->assertOk();

    $this->service->approve($applicant, $approver);
    $this->get($url)->assertNotFound();
});
