<?php

use App\Enums\ApplicantStatus;
use App\Models\Applicant;
use App\Models\JobPosition;
use App\Models\Ministry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    /** @var TestCase $this */
    $this->withoutVite();
    Storage::fake(Applicant::RESUME_DISK);
});

it('redirects the home page to the careers page', function () {
    /** @var TestCase $this */
    $this->get('/')->assertRedirect('/careers');
});

it('lists only open published positions', function () {
    /** @var TestCase $this */
    $open = JobPosition::factory()->published()->create(['title' => 'Payroll Specialist']);
    $draft = JobPosition::factory()->create(['title' => 'Secret Draft Role']);
    $closed = JobPosition::factory()->closed()->create(['title' => 'Closed Role']);
    $expired = JobPosition::factory()->expired()->create(['title' => 'Expired Role']);

    $this->get(route('careers.index'))
        ->assertOk()
        ->assertSee($open->title)
        ->assertDontSee($draft->title)
        ->assertDontSee($closed->title)
        ->assertDontSee($expired->title);
});

it('filters positions by search term', function () {
    /** @var TestCase $this */
    JobPosition::factory()->published()->create(['title' => 'Payroll Specialist']);
    JobPosition::factory()->published()->create(['title' => 'Warehouse Driver']);

    $this->get(route('careers.index', ['search' => 'payroll']))
        ->assertOk()
        ->assertSee('Payroll Specialist')
        ->assertDontSee('Warehouse Driver');
});

it('shows a published position with the application form', function () {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->published()->create([
        'description' => "We are hiring.\n\n<script>alert(1)</script>",
    ]);

    $this->get(route('careers.show', $jobPosition))
        ->assertOk()
        ->assertSee($jobPosition->title)
        ->assertSee('Submit application')
        ->assertDontSee('<script>alert(1)</script>', escape: false);
});

it('returns 404 for draft, closed and expired positions', function (string $state) {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->{$state}()->create();

    $this->get(route('careers.show', $jobPosition))->assertNotFound();
})->with(['closed', 'expired']);

it('returns 404 for a draft position', function () {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->create();

    $this->get(route('careers.show', $jobPosition))->assertNotFound();
});

it('accepts an application with a resume', function () {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->published()->create();

    $this->post(route('careers.apply', $jobPosition), [
        'first_name' => 'Lana',
        'last_name' => 'Aziz',
        'email' => 'lana@example.com',
        'phone' => '+964 750 123 4567',
        'cover_letter' => 'I would love to join.',
        'resume' => UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf'),
    ])->assertRedirect(route('careers.show', $jobPosition))
        ->assertSessionHas('application_submitted');

    $applicant = Applicant::sole();

    expect($applicant)
        ->job_position_id->toBe($jobPosition->id)
        ->full_name->toBe('Lana Aziz')
        ->status->toBe(ApplicantStatus::New);

    Storage::disk(Applicant::RESUME_DISK)->assertExists($applicant->resume_path);
});

it('validates the application', function () {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->published()->create();

    $this->post(route('careers.apply', $jobPosition), [
        'email' => 'not-an-email',
        'resume' => UploadedFile::fake()->create('cv.exe', 10),
    ])->assertSessionHasErrors(['first_name', 'last_name', 'email', 'phone', 'resume']);

    expect(Applicant::count())->toBe(0);
});

it('rejects a duplicate application for the same position', function () {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->published()->create();
    Applicant::factory()->for($jobPosition)->create(['email' => 'lana@example.com']);

    $this->post(route('careers.apply', $jobPosition), [
        'first_name' => 'Lana',
        'last_name' => 'Aziz',
        'email' => 'lana@example.com',
        'phone' => '+964 750 123 4567',
        'resume' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
    ])->assertSessionHasErrors('email');
});

it('rejects submissions that fill the honeypot field', function () {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->published()->create();

    $this->post(route('careers.apply', $jobPosition), [
        'first_name' => 'Spam',
        'last_name' => 'Bot',
        'email' => 'bot@example.com',
        'phone' => '123',
        'website' => 'http://spam.test',
        'resume' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
    ])->assertSessionHasErrors('website');
});

it('does not accept applications for closed positions', function () {
    /** @var TestCase $this */
    $jobPosition = JobPosition::factory()->closed()->create();

    $this->post(route('careers.apply', $jobPosition), [
        'first_name' => 'Lana',
        'last_name' => 'Aziz',
        'email' => 'lana@example.com',
        'phone' => '+964 750 123 4567',
        'resume' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
    ])->assertNotFound();

    expect(Applicant::count())->toBe(0);
});

it('shows the ministry of an opening that has no department', function () {
    $ministry = Ministry::factory()->create(['name' => ['en' => 'Ministry of Tourism']]);
    $jobPosition = JobPosition::factory()->published()->create(['ministry_id' => $ministry->id]);

    $this->get(route('careers.index'))->assertOk()->assertSee('Ministry of Tourism');
    $this->get(route('careers.show', $jobPosition))->assertOk()->assertSee('Ministry of Tourism');
});

/** @param  array<string, mixed>  $overrides */
function careersApplication(array $overrides = []): array
{
    return [
        'first_name' => 'Lana',
        'last_name' => 'Aziz',
        'email' => 'lana@example.com',
        'phone' => '+1 264 497 1234',
        'resume' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ...$overrides,
    ];
}

function openingWithForm(): JobPosition
{
    return JobPosition::factory()->published()->create([
        'has_application_form' => true,
        'application_questions' => [
            ['id' => 'licence', 'label' => 'Do you hold a driver licence?', 'type' => 'yes_no', 'required' => true],
            ['id' => 'skills', 'label' => 'Which tools do you use?', 'type' => 'multiple_choice', 'required' => true, 'choices' => ['Word', 'Excel']],
            ['id' => 'start', 'label' => 'When can you start?', 'type' => 'date', 'required' => false],
        ],
    ]);
}

it('shows and serves the advert documents of a published opening', function () {
    Storage::disk(JobPosition::ADVERT_DISK)->put('job-adverts/a.pdf', '%PDF-1.4');
    Storage::disk(JobPosition::ADVERT_DISK)->put('job-adverts/b.docx', 'word');

    $opening = JobPosition::factory()->published()->create([
        'description' => null,
        'advert_files' => ['job-adverts/a.pdf', 'job-adverts/b.docx'],
        'advert_file_names' => ['job-adverts/a.pdf' => 'Advert.pdf', 'job-adverts/b.docx' => 'Duties.docx'],
    ]);

    $this->get(route('careers.show', $opening))
        ->assertOk()
        ->assertSee(['Advert.pdf', 'Duties.docx'])
        ->assertSee(route('careers.word-document', [$opening, 'b.docx']))
        ->assertDontSee('About the role');

    $this->get(route('careers.document', [$opening, 'a.pdf']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename=Advert.pdf');

    $this->get(route('careers.document', [$opening, 'a.pdf']).'?download=1')->assertDownload('Advert.pdf');
    $this->get(route('careers.word-document', [$opening, 'b.docx']))->assertOk()->assertSee('docx-viewer');
    $this->get(route('careers.word-document', [$opening, 'a.pdf']))->assertNotFound();
    $this->get(route('careers.document', [$opening, 'other.pdf']))->assertNotFound();
});

it('keeps the advert documents of a draft private', function () {
    Storage::disk(JobPosition::ADVERT_DISK)->put('job-adverts/a.pdf', '%PDF-1.4');
    $draft = JobPosition::factory()->create(['advert_files' => ['job-adverts/a.pdf']]);

    $this->get(route('careers.document', [$draft, 'a.pdf']))->assertNotFound();
});

it('requires the application form to be answered', function () {
    $opening = openingWithForm();

    $this->get(route('careers.show', $opening))->assertOk()->assertSee(['Do you hold a driver licence?', 'Excel']);

    $this->post(route('careers.apply', $opening), careersApplication())
        ->assertRedirect(route('careers.show', $opening).'#apply')
        ->assertSessionHasErrors(['answers.licence', 'answers.skills'])
        ->assertSessionDoesntHaveErrors('answers.start');

    $this->post(route('careers.apply', $opening), careersApplication([
        'answers' => ['licence' => 'Maybe', 'skills' => ['Photoshop'], 'start' => 'soon'],
    ]))->assertSessionHasErrors(['answers.licence', 'answers.skills.0', 'answers.start']);

    expect(Applicant::count())->toBe(0);
});

it('keeps the answers with the application even after the form changes', function () {
    $opening = openingWithForm();

    $this->post(route('careers.apply', $opening), careersApplication([
        'answers' => ['licence' => 'Yes', 'skills' => ['Excel'], 'unknown' => 'ignored'],
    ]))->assertSessionHasNoErrors();

    $opening->update(['application_questions' => []]);

    expect(Applicant::sole()->form_answers)->toBe([
        ['question' => 'Do you hold a driver licence?', 'type' => 'yes_no', 'answer' => 'Yes'],
        ['question' => 'Which tools do you use?', 'type' => 'multiple_choice', 'answer' => ['Excel']],
        ['question' => 'When can you start?', 'type' => 'date', 'answer' => null],
    ]);
});

it('does not ask the questions when the form is switched off', function () {
    $opening = openingWithForm();
    $opening->update(['has_application_form' => false]);

    $this->get(route('careers.show', $opening))->assertDontSee('Do you hold a driver licence?');
    $this->post(route('careers.apply', $opening), careersApplication())->assertSessionHasNoErrors();

    expect(Applicant::sole()->form_answers)->toBeNull();
});

it('accepts an uploaded cover letter', function () {
    $opening = JobPosition::factory()->published()->create();

    $this->post(route('careers.apply', $opening), careersApplication([
        'cover_letter_file' => UploadedFile::fake()->create('letter.exe', 10),
    ]))->assertSessionHasErrors('cover_letter_file');

    $this->post(route('careers.apply', $opening), careersApplication([
        'cover_letter_file' => UploadedFile::fake()->create('letter.pdf', 10, 'application/pdf'),
    ]))->assertSessionHasNoErrors();

    Storage::disk(Applicant::RESUME_DISK)->assertExists(Applicant::sole()->cover_letter_path);
});

it('gives the applicant a unique code when they apply', function () {
    $opening = JobPosition::factory()->published()->create();

    $response = $this->followingRedirects()->post(route('careers.apply', $opening), careersApplication());

    $reference = Applicant::sole()->reference;

    expect($reference)->toMatch('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/')
        ->and(Applicant::factory()->create()->reference)->not->toBe($reference);
    $response->assertSee($reference);
});

it('shows the status to an applicant with the right last name and code', function (string $lastName, string $code) {
    $applicant = Applicant::factory()->create([
        'last_name' => 'O\'Neal Aziz', 'reference' => 'ABCDE-23456', 'status' => ApplicantStatus::Interview, 'notes' => 'Private note', 'rating' => 2,
    ]);

    $this->post(route('careers.check-status'), ['last_name' => $lastName, 'code' => $code])
        ->assertOk()
        ->assertSee([$applicant->jobPosition->title, 'Interview stage'])
        ->assertDontSee('Private note');
})->with([
    'as given' => ['O\'Neal Aziz', 'ABCDE-23456'],
    'different case, no dash' => [' o\'neal  aziz ', 'abcde 23456'],
]);

it('does not reveal an application when the name or code is wrong', function (string $lastName, string $code) {
    Applicant::factory()->create(['last_name' => 'Aziz', 'reference' => 'ABCDE-23456']);

    $this->post(route('careers.check-status'), ['last_name' => $lastName, 'code' => $code])
        ->assertRedirect(route('careers.status'))
        ->assertSessionHasErrors('lookup');
})->with([['Smith', 'ABCDE-23456'], ['Aziz', 'ABCDE-23457']]);

it('limits how often a status can be checked', function () {
    foreach (range(1, 10) as $attempt) {
        $this->post(route('careers.check-status'), ['last_name' => 'Aziz', 'code' => 'AAAAA-AAAAA'])->assertRedirect();
    }

    $this->post(route('careers.check-status'), ['last_name' => 'Aziz', 'code' => 'AAAAA-AAAAA'])->assertTooManyRequests();
});

it('links to the status page from the openings', function () {
    $opening = JobPosition::factory()->published()->create(['title' => 'Application Status']);

    expect($opening->slug)->not->toBe('application-status');
    $this->get(route('careers.index'))->assertSee(route('careers.status'));
    $this->get(route('careers.show', $opening))->assertSee('Already applied?');
    $this->get(route('careers.status'))->assertOk()->assertSee('Application code');
});

it('keeps applicant files away from the public', function () {
    Storage::disk(Applicant::RESUME_DISK)->put('resumes/cv.docx', 'word');
    $applicant = Applicant::factory()->create(['resume_path' => 'resumes/cv.docx']);

    $this->get(route('applicants.document', [$applicant, 'resume']))->assertNotFound();
    $this->get(route('applicants.word-document', [$applicant, 'resume']))->assertNotFound();
});
