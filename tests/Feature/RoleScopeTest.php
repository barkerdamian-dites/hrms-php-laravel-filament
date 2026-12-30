<?php

use App\Enums\ApprovalStatus;
use App\Enums\ApproverType;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\LeaveRequestStatus;
use App\Enums\RoleScope;
use App\Filament\Resources\ApprovalWorkflowResource\Pages\CreateApprovalWorkflow;
use App\Filament\Resources\ApprovalWorkflowResource\Pages\EditApprovalWorkflow;
use App\Filament\Resources\EmploymentActionResource\Pages\ListEmploymentActions;
use App\Filament\Resources\HiringWorkflowResource\Pages\CreateHiringWorkflow;
use App\Filament\Resources\LeavePolicyResource\Pages\EditLeavePolicy;
use App\Models\Applicant;
use App\Models\ApprovalWorkflow;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\EmploymentStatus;
use App\Models\HiringWorkflow;
use App\Models\JobPosition;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Ministry;
use App\Models\User;
use App\Services\EmploymentActionService;
use App\Services\HiringWorkflowService;
use App\Services\LeaveApprovalChain;
use App\Services\LeaveApprovalService;
use App\Settings\LeaveApprovalSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->role = Role::create(['name' => 'HR Manager', 'guard_name' => 'web']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole($this->superAdmin = Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));

    $this->ministry = Ministry::factory()->create();
    $this->finance = Department::factory()->create(['ministry_id' => $this->ministry->id]);
    $this->audit = Department::factory()->create(['ministry_id' => $this->ministry->id]);
    $this->elsewhere = Department::factory()->create();

    $this->employee = scopedStaff('employee', $this->ministry, $this->finance);
    $this->inDepartment = roleHolder('indepartment', $this->ministry, $this->finance);
    $this->inMinistry = roleHolder('inministry', $this->ministry, $this->audit);
    $this->outside = roleHolder('outside', $this->elsewhere->ministry, $this->elsewhere);
    $this->unlinked = User::factory()->create();
    $this->unlinked->assignRole($this->role);
});

function scopedStaff(string $name, Ministry $ministry, ?Department $department, ?User $login = null): Employer
{
    return Employer::create([
        'full_name' => ['en' => ucfirst($name)],
        'genre' => 'female',
        'email' => $name.'@example.com',
        'phone_number_1' => '+1 264 '.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'ministry_id' => $ministry->id,
        'department_id' => $department?->id,
        'user_id' => $login?->id,
        'hire_date' => '2024-01-01',
    ]);
}

function roleHolder(string $name, Ministry $ministry, ?Department $department): User
{
    $login = User::factory()->create(['name' => ucfirst($name)]);
    $login->assignRole(test()->role);
    scopedStaff($name, $ministry, $department, $login);

    return $login;
}

function scopedTransfer(RoleScope $scope): EmploymentAction
{
    ApprovalWorkflow::factory()->forType(EmploymentActionType::Transfer)->create()->steps()->create([
        'step' => 1, 'name' => 'HR', 'approver_type' => ApproverType::Role, 'role_id' => test()->role->id, 'role_scope' => $scope,
    ]);

    return app(EmploymentActionService::class)->submit(test()->employee, EmploymentActionType::Transfer, [
        'effective_from' => today()->addWeek()->toDateString(),
        'reason' => 'Needed there',
        'to_ministry_id' => test()->elsewhere->ministry_id,
        'to_department_id' => test()->elsewhere->id,
    ]);
}

/** @return array<string, bool> */
function whoCanDecide(callable $canDecide): array
{
    return collect(['inDepartment', 'inMinistry', 'outside', 'unlinked', 'admin'])
        ->mapWithKeys(fn (string $who): array => [$who => $canDecide(test()->{$who}->fresh())])
        ->all();
}

dataset('scopes', [
    'anyone' => [RoleScope::Anyone, ['inDepartment' => true, 'inMinistry' => true, 'outside' => true, 'unlinked' => true, 'admin' => true]],
    'own ministry' => [RoleScope::Ministry, ['inDepartment' => true, 'inMinistry' => true, 'outside' => false, 'unlinked' => false, 'admin' => true]],
    'own department' => [RoleScope::Department, ['inDepartment' => true, 'inMinistry' => false, 'outside' => false, 'unlinked' => false, 'admin' => true]],
]);

it('limits who can approve a transfer, by the employee\'s current place', function (RoleScope $scope, array $expected) {
    $action = scopedTransfer($scope);
    $service = app(EmploymentActionService::class);

    expect(whoCanDecide(fn (User $user): bool => $service->canDecide($action->fresh()->currentApproval(), $user)))->toBe($expected);

    // The "Needs my approval" list agrees.
    foreach ($expected as $who => $allowed) {
        $this->actingAs($this->{$who}->fresh());
        $page = new ListEmploymentActions;
        $awaiting = (new ReflectionMethod($page, 'awaitingMe'))->invoke($page, EmploymentAction::query());
        expect($awaiting->exists())->toBe($allowed, $who);
    }

    $service->approve($action->fresh()->currentApproval(), $this->inDepartment->fresh());
    expect($action->fresh()->status)->toBe(EmploymentActionStatus::Scheduled);
})->with('scopes');

it('limits who can decide a hiring stage, by the job opening\'s place', function (RoleScope $scope, array $expected) {
    HiringWorkflow::factory()->create(['steps' => [
        ['name' => 'Screening', 'applicant_status' => 'screening', 'type' => 'role', 'role_id' => $this->role->id, 'role_scope' => $scope->value],
    ]]);
    $applicant = Applicant::factory()->create([
        'job_position_id' => JobPosition::factory()->published()->create(['ministry_id' => $this->ministry->id, 'department_id' => $this->finance->id])->id,
    ]);

    expect(whoCanDecide(fn (User $user): bool => app(HiringWorkflowService::class)->canDecide($applicant->fresh(), $user)))->toBe($expected);
})->with('scopes');

it('limits who gives final approval of leave, and who approves in an employee\'s own chain', function (RoleScope $scope, array $expected) {
    $type = LeaveType::create(['name' => ['en' => 'Annual Leave'], 'default_unit' => 'DAY', 'is_paid' => true]);
    $policy = LeavePolicy::create([
        'leave_type_id' => $type->id, 'allow_hourly' => false, 'allow_half_day' => true, 'min_request_unit_minutes' => 240, 'requires_approval' => true,
        'final_approver' => LeavePolicy::FINAL_ROLE, 'final_role_id' => $this->role->id, 'final_role_scope' => $scope,
    ]);
    $request = fn (int $weeks): LeaveRequest => LeaveRequest::create([
        'employer_id' => $this->employee->id, 'ministry_id' => $this->ministry->id, 'leave_type_id' => $type->id, 'day_part' => 'FULL_DAY',
        'start_at' => today()->addWeeks($weeks), 'end_at' => today()->addWeeks($weeks), 'duration_minutes' => 480, 'duration_days' => 1,
        'status' => LeaveRequestStatus::Submitted->value,
    ])->fresh();
    $deciders = fn (LeaveRequest $request): array => whoCanDecide(fn (User $user): bool => app(LeaveApprovalService::class)->canDecide($request->fresh()->currentApproval(), $user));

    expect($deciders($request(1)))->toBe($expected);

    $policy->update(['final_approver' => LeavePolicy::FINAL_UNIT_HEAD]);
    $this->employee->update(['leave_approval_chain' => [['type' => 'role', 'role_id' => $this->role->id, 'role_scope' => $scope->value]]]);
    expect($deciders($request(3)))->toBe($expected);
})->with('scopes');

it('uses the ministry when the employee has no department', function () {
    $this->employee->update(['department_id' => null]);
    $action = scopedTransfer(RoleScope::Department);

    expect(app(EmploymentActionService::class)->canDecide($action->currentApproval(), $this->inMinistry))->toBeTrue()
        ->and(app(EmploymentActionService::class)->canDecide($action->currentApproval(), $this->outside))->toBeFalse();
});

it('counts someone acting for a person in the ministry, and not someone suspended', function () {
    $action = scopedTransfer(RoleScope::Ministry);
    $service = app(EmploymentActionService::class);

    EmploymentAction::factory()->create([
        'employer_id' => $this->outside->employer->id,
        'type' => EmploymentActionType::Acting,
        'status' => EmploymentActionStatus::InEffect,
        'effective_from' => today(),
        'acting_for_employer_id' => $this->inMinistry->employer->id,
    ]);
    expect($service->canDecide($action->currentApproval(), $this->outside->fresh()))->toBeTrue();

    $this->inMinistry->employer->update(['employment_status_id' => EmploymentStatus::create(['code' => 'suspended', 'name' => ['en' => 'Suspended']])->id]);
    expect($service->canDecide($action->currentApproval(), $this->inMinistry->fresh()))->toBeFalse();
});

it('waits for a super admin and says so when nobody there has the role', function () {
    $this->inDepartment->removeRole($this->role);
    $approval = scopedTransfer(RoleScope::Department)->currentApproval();

    expect($approval->status)->toBe(ApprovalStatus::Pending)
        ->and($approval->approverLabel())->toContain($this->finance->displayName(), 'nobody there has this role');
});

it('hands leave to the fallback approver when nobody there has the role', function () {
    $fallback = Role::create(['name' => 'leave_fallback', 'guard_name' => 'web']);
    app(LeaveApprovalSettings::class)->fill(['fallback_role_id' => $fallback->id])->save();
    $this->inDepartment->removeRole($this->role);
    $this->employee->update(['leave_approval_chain' => [['type' => 'role', 'role_id' => $this->role->id, 'role_scope' => 'department']]]);

    $plan = app(LeaveApprovalChain::class)->planFor($this->employee->fresh(), null);

    expect(array_column($plan, 'approvable'))->toBe([false, true])
        ->and($plan[1]['step']['role_id'])->toBe($fallback->id);
});

it('saves the choice on an approval workflow, and does not ask for super admins', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateApprovalWorkflow::class)
        ->fillForm([
            'name' => 'Demotion approval',
            'action_type' => EmploymentActionType::Demotion->value,
            'steps' => [
                ['name' => 'HR', 'approver_type' => 'role', 'role_id' => $this->role->id, 'role_scope' => 'ministry'],
                ['name' => 'Sign-off', 'approver_type' => 'role', 'role_id' => $this->superAdmin->id],
            ],
        ])
        ->assertSee('Who with this role')
        ->call('create')
        ->assertHasNoFormErrors();

    $workflow = ApprovalWorkflow::sole();
    expect($workflow->steps->pluck('role_scope')->all())->toBe([RoleScope::Ministry, RoleScope::Anyone]);

    Livewire::test(EditApprovalWorkflow::class, ['record' => $workflow->id])->call('save')->assertHasNoFormErrors();
    expect($workflow->fresh()->steps->pluck('role_scope')->all())->toBe([RoleScope::Ministry, RoleScope::Anyone]);
});

it('saves the choice on hiring workflows and leave policies', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateHiringWorkflow::class)
        ->fillForm(['name' => 'Hiring', 'steps' => [
            ['name' => 'HR', 'type' => 'role', 'role_id' => $this->role->id, 'role_scope' => 'department', 'applicant_status' => 'screening'],
        ]])
        ->assertSee('In the job opening&#039;s department', false)
        ->call('create')
        ->assertHasNoFormErrors();
    expect(HiringWorkflow::sole()->steps[0]['role_scope'])->toBe('department');

    $policy = LeavePolicy::create([
        'leave_type_id' => LeaveType::create(['name' => ['en' => 'Study Leave'], 'default_unit' => 'DAY', 'is_paid' => true])->id,
        'allow_hourly' => false, 'allow_half_day' => true, 'min_request_unit_minutes' => 240, 'requires_approval' => true, 'final_approver' => LeavePolicy::FINAL_ROLE, 'final_role_id' => $this->role->id,
    ]);
    Livewire::test(EditLeavePolicy::class, ['record' => $policy->id])
        ->assertSchemaStateSet(['final_role_scope' => 'anyone'])
        ->fillForm(['final_role_scope' => 'ministry'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($policy->fresh()->finalApproverLabel())->toBe('Hr Manager · employee\'s ministry');
});
