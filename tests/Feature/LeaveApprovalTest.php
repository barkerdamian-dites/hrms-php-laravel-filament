<?php

use App\Enums\ApprovalStatus;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\LeaveRequestStatus;
use App\Filament\Employee\Pages\TeamLeaveApprovals;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\LeavePolicyResource\Pages\EditLeavePolicy;
use App\Filament\Resources\LeaveRequestResource\Pages\ListLeaveRequests;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\EmploymentStatus;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Ministry;
use App\Models\Position;
use App\Models\User;
use App\Services\LeaveApprovalChain;
use App\Services\LeaveApprovalService;
use App\Settings\LeaveApprovalSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2027-03-01');

    $this->active = EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->ministry = Ministry::factory()->create();
    $this->finance = Department::factory()->create(['ministry_id' => $this->ministry->id]);

    $this->officer = Position::create(['name' => ['en' => 'Officer']]);
    $this->supervisor = Position::create(['name' => ['en' => 'Supervisor']]);
    $this->head = Position::create(['name' => ['en' => 'Head of Department']]);
    $this->secretary = Position::create(['name' => ['en' => 'Permanent Secretary']]);

    $this->hrRole = Role::create(['name' => 'hr_officer', 'guard_name' => 'web']);
    $settings = app(LeaveApprovalSettings::class);
    $this->hr = User::factory()->create();
    $this->hr->assignRole($this->hrRole);

    $this->fallbackRole = Role::create(['name' => 'leave_fallback', 'guard_name' => 'web']);
    $settings->fallback_role_id = $this->fallbackRole->id;
    $settings->save();
    $this->fallbackUser = User::factory()->create();
    $this->fallbackUser->assignRole($this->fallbackRole);

    // Permanent Secretary (ministry) ← Head of Department ← Supervisor ← Officer (all but the PS in Finance).
    $this->ps = leaveStaff('Paula Secretary', $this->secretary, null, null);
    $this->headOfDept = leaveStaff('Hana Head', $this->head, $this->ps, $this->finance);
    $this->boss = leaveStaff('Sam Supervisor', $this->supervisor, $this->headOfDept, $this->finance);
    $this->worker = leaveStaff('Tom Team', $this->officer, $this->boss, $this->finance);
    $this->deputy = leaveStaff('Erin Deputy', $this->officer, $this->boss, $this->finance);

    $this->annual = LeaveType::create(['name' => ['en' => 'Annual leave'], 'default_unit' => 'DAY', 'is_paid' => true]);
    $this->policy = LeavePolicy::create([
        'ministry_id' => null,
        'leave_type_id' => $this->annual->id,
        'allow_hourly' => false,
        'allow_half_day' => true,
        'min_request_unit_minutes' => 240,
        'requires_approval' => true,
        'final_approver' => LeavePolicy::FINAL_ROLE,
        'final_role_id' => $this->hrRole->id,
    ]);

    $this->leave = app(LeaveApprovalService::class);
    $this->chain = app(LeaveApprovalChain::class);
});

afterEach(fn () => Carbon::setTestNow());

function leaveStaff(string $name, Position $position, ?Employer $manager, ?Department $department): Employer
{
    return Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => str($name)->slug().'@example.com',
        'phone_number_1' => '+1 264 '.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => $department?->id,
        'ministry_id' => test()->ministry->id,
        'position_id' => $position->id,
        'manager_id' => $manager?->id,
        'employment_status_id' => test()->active->id,
        'hire_date' => '2024-01-01',
    ]);
}

function submitLeave(Employer $employer, string $from = '2027-03-08'): LeaveRequest
{
    $start = Carbon::parse($from);

    return LeaveRequest::create([
        'employer_id' => $employer->id,
        'ministry_id' => $employer->ministry_id,
        'leave_type_id' => test()->annual->id,
        'day_part' => 'FULL_DAY',
        'start_at' => $start->copy()->startOfDay(),
        'end_at' => $start->copy()->addDay()->endOfDay(),
        'duration_minutes' => 960,
        'duration_days' => 2,
        'status' => LeaveRequestStatus::Submitted->value,
    ]);
}

function actingIn(Employer $employee, Position $position, ?Employer $for): EmploymentAction
{
    $employee->update(['position_id' => $position->id]);

    return EmploymentAction::factory()->create([
        'employer_id' => $employee->id,
        'type' => EmploymentActionType::Acting,
        'status' => EmploymentActionStatus::InEffect,
        'effective_from' => '2027-03-01',
        'effective_to' => '2027-03-31',
        'from_position_id' => test()->officer->id,
        'to_position_id' => $position->id,
        'acting_for_employer_id' => $for?->id,
    ]);
}

it('uses a government-wide policy unless a ministry has its own', function () {
    expect(LeavePolicy::resolveFor($this->ministry->id, $this->annual->id)->id)->toBe($this->policy->id);

    $own = LeavePolicy::create([...$this->policy->only(['leave_type_id', 'allow_hourly', 'allow_half_day', 'min_request_unit_minutes']), 'ministry_id' => $this->ministry->id, 'requires_approval' => false]);

    expect(LeavePolicy::resolveFor($this->ministry->id, $this->annual->id)->id)->toBe($own->id)
        ->and(LeavePolicy::resolveFor(Ministry::factory()->create()->id, $this->annual->id)->id)->toBe($this->policy->id)
        ->and(LeavePolicy::forMinistry($this->ministry->id)->pluck('id')->all())->toBe([$own->id]);
});

it('follows the chain of command up to the head of the department, then the leave type\'s final approver', function () {
    expect($this->chain->for($this->worker))->toBe([
        ['type' => 'position', 'position_id' => $this->supervisor->id, 'unit_id' => null, 'department_id' => $this->finance->id, 'ministry_id' => $this->ministry->id],
        ['type' => 'position', 'position_id' => $this->head->id, 'unit_id' => null, 'department_id' => $this->finance->id, 'ministry_id' => $this->ministry->id],
    ]);

    expect(collect($this->chain->planFor($this->worker, $this->policy))->pluck('stage')->all())->toBe(['chain', 'chain', 'final']);

    // The head of department's own manager sits outside the department, but a direct manager is always included.
    expect(collect($this->chain->for($this->headOfDept))->pluck('type')->all())->toBe(['position'])
        ->and($this->chain->for($this->headOfDept)[0]['position_id'])->toBe($this->secretary->id);
});

it('names the person instead of the position when the position has several holders in the unit', function () {
    leaveStaff('Sue Supervisor', $this->supervisor, $this->headOfDept, $this->finance);

    expect($this->chain->for($this->worker)[0])->toBe(['type' => 'employee', 'employer_id' => $this->boss->id]);
});

it('runs every step in order, then approves the leave', function () {
    $request = submitLeave($this->worker);

    expect($request->approvals()->count())->toBe(3)
        ->and(fn () => $this->leave->approve($request->approvals()->where('step', 2)->first(), $this->headOfDept))->toThrow(AuthorizationException::class);

    $this->leave->approve($request->currentApproval(), $this->boss);
    $this->leave->approve($request->refresh()->currentApproval(), $this->headOfDept);
    expect($request->fresh()->status)->toBe(LeaveRequestStatus::ManagerApproved->value)
        ->and($this->leave->canDecide($request->currentApproval(), $this->boss))->toBeFalse();

    $this->leave->approve($request->refresh()->currentApproval(), $this->hr);

    expect($request->fresh())->status->toBe(LeaveRequestStatus::FinalApproved->value)->approved_at->not->toBeNull();
});

it('rejects the leave and skips the remaining steps', function () {
    $request = submitLeave($this->worker);

    $this->leave->reject($request->currentApproval(), $this->boss, 'Busy week');

    expect($request->fresh()->status)->toBe(LeaveRequestStatus::Rejected->value)
        ->and($request->approvals()->where('status', ApprovalStatus::Skipped)->count())->toBe(2);
});

it('approves straight away when the policy needs no approval', function () {
    $this->policy->update(['requires_approval' => false]);

    expect(submitLeave($this->worker)->fresh()->status)->toBe(LeaveRequestStatus::FinalApproved->value);
});

it('stops with the head of the unit for leave types that need no further approval', function () {
    $this->policy->update(['final_approver' => LeavePolicy::FINAL_UNIT_HEAD]);
    $request = submitLeave($this->worker);

    expect($request->approvals()->count())->toBe(2);

    $this->leave->approve($request->currentApproval(), $this->boss);
    $this->leave->approve($request->refresh()->currentApproval(), $this->headOfDept);

    expect($request->fresh()->status)->toBe(LeaveRequestStatus::FinalApproved->value);
});

it('sends final approval to a position in the employee\'s own ministry, such as the Permanent Secretary', function () {
    $this->policy->update(['final_approver' => LeavePolicy::FINAL_POSITION, 'final_position_id' => $this->secretary->id]);
    $otherMinistry = Ministry::factory()->create();
    $otherPs = leaveStaff('Olive Other', $this->secretary, null, null);
    $otherPs->update(['ministry_id' => $otherMinistry->id]);

    $request = submitLeave($this->worker);
    $final = $request->approvals()->where('step', 3)->first();

    expect($final)->approver_type->toBe('position')->position_id->toBe($this->secretary->id)->ministry_id->toBe($this->ministry->id);

    $this->leave->approve($request->currentApproval(), $this->boss);
    $this->leave->approve($request->refresh()->currentApproval(), $this->headOfDept);

    expect($this->leave->canDecide($request->refresh()->currentApproval(), $otherPs))->toBeFalse()
        ->and($this->leave->canDecide($request->currentApproval(), $this->ps))->toBeTrue();

    actingIn($this->deputy, $this->secretary, $this->ps);
    expect($this->leave->canDecide($request->currentApproval(), $this->deputy->fresh()))->toBeTrue();
});

it('can send final approval to a position in a named unit', function () {
    $hrDept = Department::factory()->create(['ministry_id' => Ministry::factory()->create()->id]);
    $director = Position::create(['name' => ['en' => 'Director of HR']]);
    $dhr = leaveStaff('Dara Director', $director, null, $hrDept);
    $dhr->update(['ministry_id' => $hrDept->ministry_id]);
    $this->policy->update(['final_approver' => LeavePolicy::FINAL_POSITION, 'final_position_id' => $director->id, 'final_ministry_id' => $hrDept->ministry_id, 'final_department_id' => $hrDept->id]);

    expect($this->chain->planFor($this->worker, $this->policy)[2]['approvable'])->toBeTrue()
        ->and($this->chain->approversFor($this->chain->planFor($this->worker, $this->policy)[2]['step'])->modelKeys())->toBe([$dhr->id]);
});

it('does not repeat the final approver when the chain already ends with them', function () {
    $this->policy->update(['final_approver' => LeavePolicy::FINAL_POSITION, 'final_position_id' => $this->secretary->id]);

    expect(collect($this->chain->planFor($this->headOfDept, $this->policy))->pluck('stage')->all())->toBe(['chain']);
});

it('sends leave to the fallback approver when there is no head of the unit', function () {
    $this->policy->update(['final_approver' => LeavePolicy::FINAL_UNIT_HEAD]);
    $this->headOfDept->update(['employment_status_id' => EmploymentStatus::create(['code' => 'terminated', 'name' => ['en' => 'Terminated']])->id]);

    $request = submitLeave($this->worker);

    expect($request->approvals()->orderBy('step')->get()->map(fn ($step): string => $step->status->value)->all())
        ->toBe([ApprovalStatus::Pending->value, ApprovalStatus::Skipped->value, ApprovalStatus::Pending->value])
        ->and($request->approvals()->where('step', 3)->first()->role_id)->toBe($this->fallbackRole->id);

    $this->leave->approve($request->currentApproval(), $this->boss);
    expect($request->fresh()->status)->not->toBe(LeaveRequestStatus::FinalApproved->value)
        ->and($this->leave->canDecide($request->refresh()->currentApproval(), $this->fallbackUser))->toBeTrue();
});

it('never approves leave by itself when the employee has no manager at all', function () {
    $this->policy->update(['final_approver' => LeavePolicy::FINAL_UNIT_HEAD]);

    $request = submitLeave($this->ps);

    expect($request->fresh()->status)->toBe(LeaveRequestStatus::Submitted->value)
        ->and($request->currentApproval()->role_id)->toBe($this->fallbackRole->id);
});

it('goes to the fallback when nobody has the final role', function () {
    $this->hr->removeRole($this->hrRole);

    $request = submitLeave($this->worker);

    expect($request->approvals()->where('step', 3)->first()->status)->toBe(ApprovalStatus::Skipped)
        ->and($request->approvals()->where('step', 4)->first()->role_id)->toBe($this->fallbackRole->id);
});

it('keeps the top step open for a super admin when there is no fallback approver', function () {
    $settings = app(LeaveApprovalSettings::class);
    $settings->fallback_role_id = null;
    $settings->save();
    $this->policy->update(['final_approver' => LeavePolicy::FINAL_UNIT_HEAD]);
    $this->headOfDept->update(['employment_status_id' => EmploymentStatus::create(['code' => 'terminated', 'name' => ['en' => 'Terminated']])->id]);

    $request = submitLeave($this->worker);
    $this->leave->approve($request->currentApproval(), $this->boss);

    expect($request->fresh()->status)->not->toBe(LeaveRequestStatus::FinalApproved->value)
        ->and($request->refresh()->currentApproval()->step)->toBe(2);
});

it('sets the final approver on the leave policy form', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);

    Livewire::test(EditLeavePolicy::class, ['record' => $this->policy->id])
        ->fillForm(['final_approver' => LeavePolicy::FINAL_POSITION, 'final_position_id' => $this->secretary->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->policy->fresh())
        ->final_approver->toBe(LeavePolicy::FINAL_POSITION)
        ->final_position_id->toBe($this->secretary->id)
        ->finalApproverLabel()->toBe('Permanent Secretary · employee\'s ministry');
});

it('lets whoever is acting in a position approve its steps, alongside the holder', function () {
    $request = submitLeave($this->worker);
    expect($this->leave->canDecide($request->currentApproval(), $this->deputy))->toBeFalse();

    actingIn($this->deputy, $this->supervisor, $this->boss);

    expect($this->leave->canDecide($request->currentApproval(), $this->deputy->fresh()))->toBeTrue()
        ->and($this->leave->canDecide($request->currentApproval(), $this->boss))->toBeTrue();

    Livewire::actingAs($this->deputy->fresh(), 'employer');
    Livewire::test(TeamLeaveApprovals::class)
        ->assertCanSeeTableRecords([$request])
        ->callAction(TestAction::make('approve')->table($request), ['comment' => 'Covering for Sam']);

    expect($request->approvals()->where('step', 1)->first())
        ->status->toBe(ApprovalStatus::Approved)
        ->action_by_employer_id->toBe($this->deputy->id);
});

it('lets someone acting in a vacant position approve its steps', function () {
    $request = submitLeave($this->worker);
    $this->boss->update(['employment_status_id' => EmploymentStatus::create(['code' => 'terminated', 'name' => ['en' => 'Terminated']])->id]);

    actingIn($this->deputy, $this->supervisor, null);

    expect($this->leave->canDecide($request->currentApproval(), $this->deputy->fresh()))->toBeTrue();
});

it('does not let anyone approve their own leave', function () {
    actingIn($this->deputy, $this->supervisor, $this->boss);
    $own = submitLeave($this->deputy->fresh());

    expect($this->leave->canDecide($own->currentApproval(), $this->deputy->fresh()))->toBeFalse()
        ->and($this->leave->canDecide($own->currentApproval(), $this->boss))->toBeTrue();
});

it('skips a step nobody can approve when the request is submitted', function () {
    $this->boss->update(['employment_status_id' => EmploymentStatus::create(['code' => 'terminated', 'name' => ['en' => 'Terminated']])->id]);
    $this->worker->update(['leave_approval_chain' => [
        ['type' => 'position', 'position_id' => $this->supervisor->id, 'unit_id' => null, 'department_id' => $this->finance->id, 'ministry_id' => $this->ministry->id],
        ['type' => 'role', 'role_id' => $this->hrRole->id],
    ]]);

    $request = submitLeave($this->worker->fresh());

    expect($request->approvals()->where('step', 1)->first()->status)->toBe(ApprovalStatus::Skipped)
        ->and($this->leave->canDecide($request->currentApproval(), $this->hr))->toBeTrue();
});

it('uses an employee\'s own chain, by person or role, when it has been changed', function () {
    $this->worker->update(['leave_approval_chain' => [
        ['type' => 'employee', 'employer_id' => $this->ps->id],
    ]]);

    $request = submitLeave($this->worker->fresh());

    expect($request->approvals()->count())->toBe(2)
        ->and($this->leave->canDecide($request->currentApproval(), $this->boss))->toBeFalse()
        ->and($this->leave->canDecide($request->currentApproval(), $this->ps))->toBeTrue();

    actingIn($this->deputy, $this->secretary, $this->ps);
    expect($this->leave->canDecide($request->currentApproval(), $this->deputy->fresh()))->toBeTrue();
});

it('edits and resets the chain from the employee page', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(EditEmployer::class, ['record' => $this->worker->id])
        ->callAction(TestAction::make('editLeaveChain')->schemaComponent('leaveApprovalChain', schema: 'form'), [
            'steps' => [
                ['type' => 'employee', 'employer_id' => $this->ps->id],
                ['type' => 'position', 'position_id' => $this->secretary->id, 'ministry_id' => $this->ministry->id, 'department_id' => null],
                ['type' => 'role', 'role_id' => $this->hrRole->id],
            ],
        ])
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    expect($this->worker->fresh()->leave_approval_chain)->toBe([
        ['type' => 'employee', 'employer_id' => $this->ps->id],
        ['type' => 'position', 'position_id' => $this->secretary->id, 'ministry_id' => $this->ministry->id, 'department_id' => null, 'unit_id' => null],
        ['type' => 'role', 'role_id' => $this->hrRole->id],
    ]);

    Livewire::test(EditEmployer::class, ['record' => $this->worker->id])
        ->callAction(TestAction::make('resetLeaveChain')->schemaComponent('leaveApprovalChain', schema: 'form'));

    expect($this->worker->fresh()->leave_approval_chain)->toBeNull();
});

it('shows leave waiting for the signed-in admin and lets them approve it', function () {
    $this->worker->update(['leave_approval_chain' => [['type' => 'role', 'role_id' => $this->hrRole->id]]]);
    $request = submitLeave($this->worker->fresh());
    $other = submitLeave($this->deputy);

    $this->hr->givePermissionTo(Permission::firstOrCreate(['name' => 'ViewAny:LeaveRequest', 'guard_name' => 'web']));
    $this->actingAs($this->hr);

    Livewire::test(ListLeaveRequests::class)
        ->assertSet('activeTab', 'mine')
        ->assertCanSeeTableRecords([$request])
        ->assertCanNotSeeTableRecords([$other])
        ->callAction(TestAction::make('approve')->table($request), ['comment' => 'OK']);

    expect($request->fresh()->status)->toBe(LeaveRequestStatus::FinalApproved->value);
});
