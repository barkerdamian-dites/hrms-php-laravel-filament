<?php

use App\Enums\ApplicantStatus;
use App\Enums\ApprovalStatus;
use App\Enums\JobPositionStatus;
use App\Filament\Employee\Pages\Dashboard;
use App\Filament\Employee\Pages\HiringApprovals;
use App\Filament\Resources\ApplicantResource\Pages\EditApplicant;
use App\Filament\Resources\ApplicantResource\Pages\ListApplicants;
use App\Filament\Resources\HiringWorkflowResource\Pages\CreateHiringWorkflow;
use App\Filament\Resources\JobPositionResource\Pages\CreateJobPosition;
use App\Filament\Resources\JobPositionResource\Pages\ListJobPositions;
use App\Models\Applicant;
use App\Models\Department;
use App\Models\Employer;
use App\Models\HiringWorkflow;
use App\Models\JobPosition;
use App\Models\Ministry;
use App\Models\Position;
use App\Models\Unit;
use App\Models\User;
use App\Services\HiringWorkflowService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(Applicant::RESUME_DISK);
    $this->service = app(HiringWorkflowService::class);
    $this->hrRole = Role::create(['name' => 'HR Manager', 'guard_name' => 'web']);
    $this->hr = User::factory()->create();
    $this->hr->assignRole($this->hrRole);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));

    $this->ministry = Ministry::factory()->create();
    $this->secretary = Position::create(['name' => ['en' => 'Permanent Secretary']]);
    $this->ps = hiringStaff('ps@example.com', $this->ministry, $this->secretary);
    $this->minister = hiringStaff('minister@example.com', $this->ministry);

    // HR by role, then the opening's own Permanent Secretary by position, then a named person.
    $this->workflow = HiringWorkflow::factory()->create(['steps' => [
        ['name' => 'Screening', 'applicant_status' => 'screening', 'type' => 'role', 'role_id' => $this->hrRole->id],
        ['name' => 'PS review', 'applicant_status' => 'interview', 'type' => 'position', 'position_id' => $this->secretary->id, 'ministry_id' => null],
        ['name' => 'Sign-off', 'applicant_status' => 'offer', 'type' => 'employee', 'employer_id' => $this->minister->id],
    ]]);
    $this->opening = JobPosition::factory()->published()->create(['ministry_id' => $this->ministry->id]);
});

function hiringStaff(string $email, Ministry $ministry, ?Position $position = null): Employer
{
    return Employer::create([
        'full_name' => ['en' => str($email)->before('@')->title()->toString()],
        'genre' => 'male',
        'email' => $email,
        'phone_number_1' => '+1 264'.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1980-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'ministry_id' => $ministry->id,
        'position_id' => $position?->id,
        'hire_date' => '2020-01-01',
    ]);
}

/** @return array<string, mixed> */
function applicantDetails(): array
{
    return [
        'date_of_birth' => '1995-04-12', 'genre' => 'female', 'marital_status' => 'married', 'phone_number_2' => null,
        'emergency_contact' => [['name' => 'Rose Webster', 'phone' => '+1 264 497 0000', 'relation' => 'parent']],
    ];
}

function applicantFor(JobPosition $opening): Applicant
{
    return Applicant::factory()->create(['job_position_id' => $opening->id]);
}

it('takes an application through every stage in order before it can be accepted', function () {
    $applicant = applicantFor($this->opening);

    expect($applicant->status)->toBe(ApplicantStatus::Screening)
        ->and($applicant->approvals()->count())->toBe(3)
        ->and($this->service->canDecide($applicant, $this->ps))->toBeFalse()
        ->and(fn () => $this->service->accept($applicant))->toThrow(LogicException::class);

    $this->service->approve($applicant, $this->hr, 'Good CV');
    expect($applicant->status)->toBe(ApplicantStatus::Interview)
        ->and($this->service->canDecide($applicant, $this->hr))->toBeFalse()
        ->and($this->service->canDecide($applicant, $this->ps))->toBeTrue();

    $this->service->approve($applicant, $this->ps);
    $this->service->approve($applicant, $this->minister);
    expect($applicant->refresh()->status)->toBe(ApplicantStatus::Approved)
        ->and($applicant->canBeConvertedToEmployee())->toBeFalse();

    $applicant->saveDetails(applicantDetails());
    $this->service->accept($applicant);
    expect($applicant->status)->toBe(ApplicantStatus::Hired)
        ->and($applicant->canBeConvertedToEmployee())->toBeTrue();
});

it('ends the application when any stage rejects it', function () {
    $applicant = applicantFor($this->opening);
    $this->service->approve($applicant, $this->hr);
    $this->service->reject($applicant, $this->ps, 'Not enough experience');

    $applicant = $applicant->fresh();

    expect($applicant->status)->toBe(ApplicantStatus::Rejected)
        ->and($applicant->rejection_reason)->toBe('Not enough experience')
        ->and($applicant->approvals->pluck('status')->all())->toBe([ApprovalStatus::Approved, ApprovalStatus::Rejected, ApprovalStatus::Skipped])
        ->and($this->service->canDecide($applicant, $this->admin))->toBeFalse()
        ->and(fn () => $this->service->approve($applicant, $this->minister))->toThrow(AuthorizationException::class)
        ->and(fn () => $applicant->update(['status' => ApplicantStatus::Interview]))->toThrow(LogicException::class);
});

it('cannot be bypassed by changing the status directly', function () {
    $applicant = applicantFor($this->opening);

    expect(fn () => $applicant->update(['status' => ApplicantStatus::Hired]))->toThrow(LogicException::class);
});

it('only lets the approver of the current stage reject', function () {
    $applicant = applicantFor($this->opening);

    expect($this->service->canReject($applicant, $this->minister))->toBeFalse()
        ->and(fn () => $this->service->reject($applicant, $this->minister, 'No'))->toThrow(AuthorizationException::class);
});

it('never lets staff decide their own application', function () {
    $applicant = Applicant::factory()->create(['job_position_id' => $this->opening->id, 'email' => 'PS@example.com']);
    $this->service->approve($applicant, $this->hr);

    expect($this->service->canDecide($applicant, $this->ps))->toBeFalse();
});

it('waits at a stage whose post is vacant instead of skipping it', function () {
    $this->ps->delete();
    $applicant = applicantFor($this->opening);
    $this->service->approve($applicant, $this->hr);

    expect($applicant->currentApproval()->name)->toBe('PS review')
        ->and($this->service->canDecide($applicant, $this->minister))->toBeFalse()
        ->and($this->service->canDecide($applicant, $this->admin))->toBeTrue();
});

it('uses the opening\'s workflow, then the ministry\'s, then the one for all ministries', function () {
    expect($this->opening->hiringWorkflow()->id)->toBe($this->workflow->id);

    $ministryWorkflow = HiringWorkflow::factory()->create(['ministry_id' => $this->ministry->id]);
    expect($this->opening->hiringWorkflow()->id)->toBe($ministryWorkflow->id);

    $this->opening->update(['hiring_workflow_id' => $this->workflow->id]);
    expect($this->opening->hiringWorkflow()->id)->toBe($this->workflow->id);
});

it('keeps the stages an application started with when the workflow is edited', function () {
    $applicant = applicantFor($this->opening);
    $this->workflow->update(['steps' => [$this->workflow->steps[0]]]);

    expect($applicant->approvals()->count())->toBe(3);
});

it('accepts applications without a workflow and starts them later', function () {
    $steps = $this->workflow->steps;
    $this->workflow->delete();
    $applicant = applicantFor($this->opening);
    expect($applicant->status)->toBe(ApplicantStatus::New)->and($applicant->approvals()->exists())->toBeFalse();

    HiringWorkflow::factory()->create(['steps' => $steps]);
    $this->actingAs($this->admin);
    Livewire::test(EditApplicant::class, ['record' => $applicant->id])->callAction('startWorkflow')->assertNotified();

    expect($applicant->fresh()->status)->toBe(ApplicantStatus::Screening);
});

it('blocks publishing an opening that has no workflow', function () {
    $this->workflow->update(['is_active' => false]);
    $this->actingAs($this->admin);
    $draft = JobPosition::factory()->create();

    Livewire::test(ListJobPositions::class)->callAction(TestAction::make('publish')->table($draft))->assertNotified('Not published');
    expect($draft->refresh()->status)->toBe(JobPositionStatus::Draft);

    Livewire::test(CreateJobPosition::class)
        ->fillForm(['title' => 'Clerk', 'ministry_id' => $this->ministry->id, 'employment_type' => 'full_time', 'description' => 'Text', 'status' => 'published'])
        ->call('create')
        ->assertHasFormErrors(['status']);
});

it('builds a workflow in the editor', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateHiringWorkflow::class)
        ->fillForm(['name' => 'Senior posts', 'steps' => [
            ['name' => 'PS interview', 'type' => 'position', 'position_id' => $this->secretary->id, 'applicant_status' => 'interview'],
            ['name' => 'Minister', 'type' => 'employee', 'employer_id' => $this->minister->id, 'applicant_status' => 'offer'],
        ]])
        ->assertSee('In the job opening&#039;s ministry', false)
        ->call('create')
        ->assertHasNoFormErrors();

    $steps = HiringWorkflow::where('name', 'Senior posts')->sole()->steps;
    expect($steps)->toHaveCount(2)
        ->and($steps[0])->toMatchArray(['type' => 'position', 'position_id' => $this->secretary->id])
        ->and($steps[1])->toMatchArray(['type' => 'employee', 'employer_id' => $this->minister->id]);
});

it('approves, accepts and rejects from the admin panel', function () {
    $this->actingAs($this->admin);
    $applicant = applicantFor($this->opening);

    $page = Livewire::test(EditApplicant::class, ['record' => $applicant->id])->assertActionHidden('accept')->assertSee('PS review');
    foreach (range(1, 3) as $stage) {
        $page->callAction('approve', ['comment' => "Stage {$stage} fine"])->assertHasNoActionErrors();
    }
    $page->assertActionHidden('approve')->assertActionDisabled('accept')
        ->callAction('enterDetails', applicantDetails())->assertHasNoActionErrors()
        ->callAction('accept')->assertActionVisible('convertToEmployee');
    expect($applicant->fresh()->status)->toBe(ApplicantStatus::Hired);

    $second = applicantFor($this->opening);
    Livewire::test(ListApplicants::class)
        ->callAction(TestAction::make('reject')->table($second), ['comment' => ''])->assertHasActionErrors(['comment' => 'required']);
    Livewire::test(ListApplicants::class)
        ->callAction(TestAction::make('reject')->table($second), ['comment' => 'No']);
    expect($second->fresh()->status)->toBe(ApplicantStatus::Rejected);
});

it('lets approvers decide from the employee portal and read the files at their stage only', function () {
    Storage::disk(Applicant::RESUME_DISK)->put('resumes/cv.pdf', 'pdf');
    $applicant = Applicant::factory()->create(['job_position_id' => $this->opening->id, 'resume_path' => 'resumes/cv.pdf']);
    $file = route('applicants.document', [$applicant, 'resume']);

    Filament::setCurrentPanel('employee');
    $this->actingAs($this->ps, 'employer');
    Livewire::test(HiringApprovals::class)->assertCanNotSeeTableRecords([$applicant]);
    $this->get($file)->assertNotFound();

    $this->service->approve($applicant, $this->hr);
    $this->get($file)->assertOk();
    Livewire::test(Dashboard::class)->assertSee(['Job applications', $applicant->jobPosition->title]);
    Livewire::test(HiringApprovals::class)
        ->assertCanSeeTableRecords([$applicant])
        ->callAction(TestAction::make('approve')->table($applicant), ['comment' => 'Strong']);

    expect($applicant->fresh()->status)->toBe(ApplicantStatus::Offer)
        ->and($applicant->approvals()->where('step', 2)->sole()->action_by_employer_id)->toBe($this->ps->id);
    $this->get($file)->assertNotFound();
});

it('shows applicants where they are without naming approvers or the rejection reason', function () {
    $applicant = applicantFor($this->opening);
    $lookup = fn () => $this->post(route('careers.check-status'), ['last_name' => $applicant->last_name, 'code' => $applicant->reference])->assertOk();

    $this->service->approve($applicant, $this->hr);
    $lookup()->assertSee('aria-current="step"', false)->assertSee('Interview stage')->assertDontSee('PS review');

    $this->service->approve($applicant, $this->ps);
    $this->service->approve($applicant, $this->minister);
    $lookup()->assertSee(['All stages passed', 'Offer stage'])->assertDontSee('bg-stone-200', false);

    $this->service->reject($applicant, $this->admin, 'Failed the reference check');
    $lookup()->assertSee('Not successful')->assertDontSee(['Failed the reference check', 'Offer stage']);
});

it('asks the holder of a position in a unit when a stage names one', function () {
    $analyst = Position::create(['name' => ['en' => 'Analyst']]);
    $department = Department::factory()->create(['ministry_id' => $this->ministry->id]);
    $unit = Unit::factory()->create(['department_id' => $department->id]);
    $inUnit = hiringStaff('in-unit@example.com', $this->ministry, $analyst);
    $inUnit->update(['unit_id' => $unit->id]);
    $elsewhere = hiringStaff('elsewhere@example.com', $this->ministry, $analyst);
    $this->workflow->update(['steps' => [
        ['name' => 'Unit review', 'applicant_status' => 'screening', 'type' => 'position', 'position_id' => $analyst->id, 'ministry_id' => $this->ministry->id, 'department_id' => $department->id, 'unit_id' => $unit->id],
    ]]);

    $applicant = applicantFor($this->opening);

    expect($this->service->canDecide($applicant, $inUnit->fresh()))->toBeTrue()
        ->and($this->service->canDecide($applicant, $elsewhere))->toBeFalse()
        ->and($this->service->progress($applicant)[0]['unit'])->toBe($unit->displayName().' · '.$department->displayName());
});
