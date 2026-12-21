<?php

use App\Enums\ApprovalStatus;
use App\Enums\ApproverType;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Models\ApprovalWorkflow;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\EmploymentStatus;
use App\Models\Ministry;
use App\Models\Position;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\EmploymentActionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->service = app(EmploymentActionService::class);
    $this->hrRole = Role::create(['name' => 'HR Manager', 'guard_name' => 'web']);
    $this->hr = User::factory()->create();
    $this->hr->assignRole($this->hrRole);
    $this->structure = SalaryStructure::create(['name' => 'Standard', 'default_currency_code' => 'USD', 'is_active' => true]);
    $this->active = EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->department = Department::factory()->create();
    $this->position = Position::create(['name' => ['en' => 'Officer']]);
    $this->manager = makeStaff($this->department, null, 'manager@example.com');
    $this->employee = makeStaff($this->department, $this->manager, 'employee@example.com');
    $this->employee->compensations()->create([
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 1000,
        'effective_from' => '2026-01-01',
    ]);
});

function makeStaff(Department $department, ?Employer $manager, string $email): Employer
{
    return Employer::create([
        'full_name' => ['en' => str($email)->before('@')->title()->toString()],
        'genre' => 'male',
        'email' => $email,
        'phone_number_1' => '+964 75'.fake()->unique()->numerify('########'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => $department->id,
        'ministry_id' => $department->ministry_id,
        'position_id' => test()->position->id,
        'manager_id' => $manager?->id,
        'employment_status_id' => test()->active->id,
        'hire_date' => '2024-01-01',
    ]);
}

function workflowFor(EmploymentActionType $type): ApprovalWorkflow
{
    return ApprovalWorkflow::factory()->forType($type)->withManagerThenRole(test()->hrRole)->create();
}

/** Submit and run the action through both approval steps. */
function approveFully(EmploymentActionType $type, array $data): EmploymentAction
{
    workflowFor($type);
    $action = test()->service->submit(test()->employee, $type, $data);

    test()->service->approve($action->approvals[0], test()->manager, 'OK');
    test()->service->approve($action->fresh()->approvals[1], test()->hr, 'Approved');

    return $action->fresh();
}

function salaryOn(Employer $employer, string $date): ?float
{
    $compensation = $employer->compensations()
        ->whereDate('effective_from', '<=', $date)
        ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
        ->latest('effective_from')
        ->first();

    return $compensation ? (float) $compensation->basic_salary : null;
}

afterEach(fn () => Carbon::setTestNow());

it('refuses to submit without an approval workflow', function () {
    $this->service->submit($this->employee, EmploymentActionType::Promotion, ['effective_from' => today()]);
})->throws(LogicException::class, 'No active approval workflow');

it('builds the approval chain from the workflow and resolves the direct manager', function () {
    workflowFor(EmploymentActionType::Transfer);

    $action = $this->service->submit($this->employee, EmploymentActionType::Transfer, ['effective_from' => today()->addWeek()]);

    expect($action->status)->toBe(EmploymentActionStatus::Pending)
        ->and($action->approvals)->toHaveCount(2)
        ->and($action->approvals[0]->approver_type)->toBe(ApproverType::DirectManager)
        ->and($action->approvals[0]->manager_employer_id)->toBe($this->manager->id)
        ->and($action->approvals[1]->role_id)->toBe($this->hrRole->id);
});

it('prefers the ministry\'s own workflow over the general one', function () {
    workflowFor(EmploymentActionType::Transfer);
    $ministryWorkflow = ApprovalWorkflow::factory()->forType(EmploymentActionType::Transfer)->withRoleStep($this->hrRole)
        ->create(['ministry_id' => $this->employee->ministry_id]);

    $action = $this->service->submit($this->employee, EmploymentActionType::Transfer, ['effective_from' => today()->addWeek()]);

    expect(ApprovalWorkflow::resolveFor(EmploymentActionType::Transfer, $this->employee->ministry_id)->id)->toBe($ministryWorkflow->id)
        ->and($action->approvals)->toHaveCount(1);
});

it('skips the manager step when the employee has no manager', function () {
    workflowFor(EmploymentActionType::Transfer);
    $this->employee->update(['manager_id' => null]);

    $action = $this->service->submit($this->employee, EmploymentActionType::Transfer, ['effective_from' => today()->addWeek()]);

    expect($action->approvals[0]->status)->toBe(ApprovalStatus::Skipped)
        ->and($action->currentApproval()->step)->toBe(2);
});

it('enforces the order and the approvers of the chain', function () {
    workflowFor(EmploymentActionType::Transfer);
    $action = $this->service->submit($this->employee, EmploymentActionType::Transfer, ['effective_from' => today()->addWeek()]);
    $outsider = User::factory()->create();

    expect($this->service->canDecide($action->approvals[1], $this->hr))->toBeFalse()
        ->and($this->service->canDecide($action->approvals[0], $this->hr))->toBeFalse()
        ->and($this->service->canDecide($action->approvals[0], $this->employee))->toBeFalse()
        ->and($this->service->canDecide($action->approvals[0], $this->manager))->toBeTrue();

    $this->service->approve($action->approvals[0], $this->manager);
    $action->refresh();

    expect($this->service->canDecide($action->approvals[1], $outsider))->toBeFalse()
        ->and($this->service->canDecide($action->approvals[1], $this->hr))->toBeTrue();

    $this->service->approve($action->approvals[1], $outsider);
})->throws(AuthorizationException::class);

it('lets a super admin decide any step', function () {
    workflowFor(EmploymentActionType::Transfer);
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $action = $this->service->submit($this->employee, EmploymentActionType::Transfer, ['effective_from' => today()->addWeek()]);

    expect($this->service->canDecide($action->approvals[0], $admin))->toBeTrue();
});

it('stops the action when a step rejects it', function () {
    workflowFor(EmploymentActionType::Promotion);
    $action = $this->service->submit($this->employee, EmploymentActionType::Promotion, ['effective_from' => today()]);

    $this->service->reject($action->approvals[0], $this->manager, 'Not yet');
    $action->refresh();

    expect($action->status)->toBe(EmploymentActionStatus::Rejected)
        ->and($action->approvals[1]->status)->toBe(ApprovalStatus::Skipped)
        ->and($this->employee->fresh()->position_id)->toBe($this->position->id);
});

it('applies a promotion with a new position and salary from the start date', function () {
    Carbon::setTestNow('2026-12-17');
    $senior = Position::create(['name' => ['en' => 'Senior Officer']]);

    $action = approveFully(EmploymentActionType::Promotion, [
        'effective_from' => '2026-12-17',
        'to_position_id' => $senior->id,
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 1400,
    ]);

    expect($action->status)->toBe(EmploymentActionStatus::Completed)
        ->and($action->from_position_id)->toBe($this->position->id)
        ->and($this->employee->fresh()->position_id)->toBe($senior->id)
        ->and(salaryOn($this->employee, '2026-12-16'))->toBe(1000.0)
        ->and(salaryOn($this->employee, '2026-12-17'))->toBe(1400.0);
});

it('waits for the start date before applying a future action', function () {
    Carbon::setTestNow('2026-12-17');
    $senior = Position::create(['name' => ['en' => 'Senior Officer']]);

    $action = approveFully(EmploymentActionType::Promotion, [
        'effective_from' => '2027-01-01',
        'to_position_id' => $senior->id,
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 1400,
    ]);

    expect($action->status)->toBe(EmploymentActionStatus::Scheduled)
        ->and($this->employee->fresh()->position_id)->toBe($this->position->id);

    Carbon::setTestNow('2027-01-01');
    expect($this->service->processDue())->toBe(['applied' => 1, 'reverted' => 0])
        ->and($action->fresh()->status)->toBe(EmploymentActionStatus::Completed)
        ->and($this->employee->fresh()->position_id)->toBe($senior->id);
});

it('transfers an employee to another ministry and department', function () {
    Carbon::setTestNow('2026-12-17');
    $ministry = Ministry::factory()->create();
    $department = Department::factory()->for($ministry)->create();

    approveFully(EmploymentActionType::Transfer, [
        'effective_from' => '2026-12-17',
        'to_ministry_id' => $ministry->id,
        'to_department_id' => $department->id,
    ]);

    expect($this->employee->fresh())
        ->ministry_id->toBe($ministry->id)
        ->department_id->toBe($department->id)
        ->and(salaryOn($this->employee, '2026-12-20'))->toBe(1000.0);
});

it('transfers an employee to a post directly under a ministry, with no department', function () {
    Carbon::setTestNow('2026-12-17');
    $ministry = Ministry::factory()->create();
    $secretary = Position::create(['name' => ['en' => 'Permanent Secretary']]);

    approveFully(EmploymentActionType::Transfer, [
        'effective_from' => '2026-12-17',
        'to_ministry_id' => $ministry->id,
        'to_department_id' => null,
        'to_position_id' => $secretary->id,
    ]);

    expect($this->employee->fresh())
        ->ministry_id->toBe($ministry->id)
        ->department_id->toBeNull()
        ->position_id->toBe($secretary->id);
});

it('keeps the department when an action does not move the employee', function () {
    Carbon::setTestNow('2026-12-17');
    $senior = Position::create(['name' => ['en' => 'Senior Officer']]);

    approveFully(EmploymentActionType::Promotion, [
        'effective_from' => '2026-12-17',
        'to_position_id' => $senior->id,
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 1200,
    ]);

    expect($this->employee->fresh()->department_id)->toBe($this->department->id);
});

it('runs an acting appointment and restores position and pay afterwards', function () {
    Carbon::setTestNow('2026-12-17');
    $director = Position::create(['name' => ['en' => 'Director']]);

    $action = approveFully(EmploymentActionType::Acting, [
        'effective_from' => '2026-12-17',
        'effective_to' => '2027-01-31',
        'to_position_id' => $director->id,
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 1800,
    ]);

    expect($action->status)->toBe(EmploymentActionStatus::InEffect)
        ->and($this->employee->fresh()->position_id)->toBe($director->id)
        ->and($this->employee->fresh()->activeActing?->id)->toBe($action->id)
        ->and(salaryOn($this->employee, '2027-01-15'))->toBe(1800.0);

    Carbon::setTestNow('2027-02-01');
    $this->service->processDue();

    expect($action->fresh()->status)->toBe(EmploymentActionStatus::Completed)
        ->and($this->employee->fresh()->position_id)->toBe($this->position->id)
        ->and(salaryOn($this->employee, '2027-01-31'))->toBe(1800.0)
        ->and(salaryOn($this->employee, '2027-02-01'))->toBe(1000.0);
});

it('suspends on reduced pay and restores status and pay when lifted early', function () {
    Carbon::setTestNow('2026-12-17');

    $action = approveFully(EmploymentActionType::Suspension, [
        'effective_from' => '2026-12-17',
        'effective_to' => null,
        'pay_percentage' => 50,
    ]);

    expect($action->status)->toBe(EmploymentActionStatus::InEffect)
        ->and($this->employee->fresh()->employmentStatus->code)->toBe('suspended')
        ->and(salaryOn($this->employee, '2026-12-20'))->toBe(500.0);

    Carbon::setTestNow('2027-01-10');
    $this->service->endEarly($action->fresh(), Carbon::parse('2027-01-09'));

    expect($action->fresh()->status)->toBe(EmploymentActionStatus::Completed)
        ->and($this->employee->fresh()->employment_status_id)->toBe($this->active->id)
        ->and(salaryOn($this->employee, '2027-01-09'))->toBe(500.0)
        ->and(salaryOn($this->employee, '2027-01-10'))->toBe(1000.0);
});

it('terminates employment and stops pay after the last day', function () {
    Carbon::setTestNow('2026-12-17');

    approveFully(EmploymentActionType::Termination, ['effective_from' => '2026-12-31', 'reason' => 'Misconduct']);
    Carbon::setTestNow('2026-12-31');
    $this->service->processDue();

    expect($this->employee->fresh()->employmentStatus->code)->toBe('terminated')
        ->and(salaryOn($this->employee, '2026-12-31'))->toBe(1000.0)
        ->and(salaryOn($this->employee, '2027-01-01'))->toBeNull();

    workflowFor(EmploymentActionType::Promotion);
    $this->service->submit($this->employee->fresh(), EmploymentActionType::Promotion, ['effective_from' => '2027-01-05']);
})->throws(LogicException::class, 'already been terminated');

it('cancels an action that has not started', function () {
    workflowFor(EmploymentActionType::Transfer);
    $action = $this->service->submit($this->employee, EmploymentActionType::Transfer, ['effective_from' => today()->addWeek()]);

    $this->service->cancel($action);

    expect($action->fresh()->status)->toBe(EmploymentActionStatus::Cancelled)
        ->and($action->approvals()->where('status', ApprovalStatus::Pending)->count())->toBe(0);
});
