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
