<?php

use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\LeaveRequestStatus;
use App\Filament\Pages\OrganizationChart;
use App\Filament\Pages\Reports\EmployeeReport;
use App\Filament\Pages\TeamChart;
use App\Filament\Resources\DepartmentResource\Pages\EditDepartment;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\EmployerResource\Pages\ListEmployers;
use App\Filament\Resources\JobPositionResource\Pages\EditJobPosition;
use App\Filament\Resources\LeavePolicyResource\Pages\EditLeavePolicy;
use App\Filament\Resources\UnitResource\Pages\CreateUnit;
use App\Filament\Resources\UnitResource\Pages\EditUnit;
use App\Filament\Resources\UnitResource\Pages\ListUnits;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\EmploymentStatus;
use App\Models\JobPosition;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Ministry;
use App\Models\Position;
use App\Models\Unit;
use App\Models\User;
use App\Services\DefaultManagerService;
use App\Services\EmploymentActionService;
use App\Services\LeaveApprovalChain;
use App\Services\LeaveApprovalService;
use App\Services\LeaveSummaryService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->active = EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->suspended = EmploymentStatus::create(['code' => 'suspended', 'name' => ['en' => 'Suspended']]);

    $this->ministry = Ministry::factory()->create();
    $this->department = Department::factory()->create(['ministry_id' => $this->ministry->id, 'name' => ['en' => 'Finance']]);

    $this->secretary = Position::create(['name' => ['en' => 'Permanent Secretary']]);
    $this->director = Position::create(['name' => ['en' => 'Director'], 'reports_to_position_id' => $this->secretary->id]);
    $this->manager = Position::create(['name' => ['en' => 'Unit Manager']]);
    $this->clerk = Position::create(['name' => ['en' => 'Clerk']]);

    $this->ps = unitStaff('Pat Secretary', $this->secretary, null);
    $this->head = unitStaff('Dana Director', $this->director, $this->department);
    $this->unitHead = unitStaff('Uma Unit', $this->manager, $this->department);
    $this->unit = Unit::factory()->create(['department_id' => $this->department->id, 'name' => ['en' => 'Payroll Unit'], 'head_employer_id' => $this->unitHead->id]);
    $this->worker = unitStaff('Wes Worker', $this->clerk, $this->department, $this->unit);

    $this->chain = app(LeaveApprovalChain::class);
});

function unitStaff(string $name, Position $position, ?Department $department, ?Unit $unit = null): Employer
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
        'unit_id' => $unit?->id,
        'ministry_id' => test()->ministry->id,
        'position_id' => $position->id,
        'employment_status_id' => test()->active->id,
        'hire_date' => '2024-01-01',
    ])->fresh();
}

/** @return array<int, string> Who approves the employee's leave, in order. */
function unitApprovers(Employer $employee): array
{
    $chain = app(LeaveApprovalChain::class);

    return array_map(fn (array $step): string => $chain->approversFor($step)->map->getTranslation('full_name', 'en')->implode(' / '), $chain->for($employee->fresh()));
}

function unitLeave(Employer $employee): LeaveRequest
{
    $type = LeaveType::create(['name' => ['en' => 'Vacation'], 'default_unit' => 'DAY', 'is_paid' => true]);
    LeavePolicy::create(['leave_type_id' => $type->id, 'allow_hourly' => false, 'allow_half_day' => true, 'min_request_unit_minutes' => 240, 'requires_approval' => true, 'final_approver' => LeavePolicy::FINAL_UNIT_HEAD]);
    $start = today()->addWeek();

    $request = LeaveRequest::create([
        'employer_id' => $employee->id,
        'ministry_id' => $employee->ministry_id,
        'leave_type_id' => $type->id,
        'day_part' => 'FULL_DAY',
        'start_at' => $start,
        'end_at' => $start->copy()->endOfDay(),
        'duration_minutes' => 480,
        'status' => LeaveRequestStatus::Submitted->value,
    ]);
    app(LeaveApprovalService::class)->start($request);

    return $request->fresh();
}

function unitAdmin(): void
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    test()->actingAs($admin);
}

it('puts the head in the unit, reporting to the head of the department', function () {
    expect($this->unitHead->fresh()->unit_id)->toBe($this->unit->id)
        ->and($this->unitHead->fresh()->manager_id)->toBe($this->head->id)
        ->and($this->worker->fresh()->manager_id)->toBe($this->unitHead->id)
        ->and($this->head->fresh()->manager_id)->toBe($this->ps->id);
});

it('sends unit staff leave to the unit head and then the department head', function () {
    $request = unitLeave($this->worker);
    $service = app(LeaveApprovalService::class);

    expect(unitApprovers($this->worker))->toBe(['Uma Unit', 'Dana Director'])
        ->and(unitApprovers($this->unitHead))->toBe(['Dana Director'])
        ->and($service->canDecide($request->currentApproval(), $this->head->fresh()))->toBeFalse();

    $service->approve($request->currentApproval(), $this->unitHead->fresh());
    $request = $request->fresh();
    expect($request->status)->toBe(LeaveRequestStatus::ManagerApproved->value);

    $service->approve($request->currentApproval(), $this->head->fresh());
    expect($request->fresh()->status)->toBe(LeaveRequestStatus::FinalApproved->value);
});

it('hands a waiting unit head step to the new head', function () {
    $request = unitLeave($this->worker);
    $newHead = unitStaff('Nia New', $this->manager, $this->department, $this->unit);
    $this->unit->fresh()->update(['head_employer_id' => $newHead->id]);
    $service = app(LeaveApprovalService::class);

    expect($service->canDecide($request->currentApproval(), $newHead->fresh()))->toBeTrue()
        ->and($service->canDecide($request->currentApproval(), $this->unitHead->fresh()))->toBeFalse();
});

it('lets whoever is acting for the unit head approve', function () {
    $actor = unitStaff('Ada Acting', $this->clerk, $this->department);
    EmploymentAction::create(['employer_id' => $actor->id, 'type' => EmploymentActionType::Acting, 'status' => EmploymentActionStatus::InEffect, 'effective_from' => today(), 'effective_to' => today()->addMonth(), 'to_position_id' => $this->manager->id, 'acting_for_employer_id' => $this->unitHead->id]);

    expect($this->chain->approversFor(['type' => 'unit_head', 'unit_id' => $this->unit->id])->modelKeys())->toContain($actor->id, $this->unitHead->id);
});

it('goes straight to the department head when the unit has no working head', function (bool $removed) {
    $removed
        ? $this->unit->update(['head_employer_id' => null])
        : $this->unitHead->fresh()->update(['employment_status_id' => $this->suspended->id]);

    expect($this->worker->fresh()->manager_id)->toBe($this->head->id)
        ->and(unitApprovers($this->worker))->toBe(['Dana Director']);
})->with(['no head' => [true], 'suspended head' => [false]]);

it('keeps the unit head and department head in the chain when the manager was chosen by hand', function () {
    $deputy = unitStaff('Dee Deputy', $this->clerk, $this->department);
    $this->worker->update(['manager_set_manually' => true, 'manager_id' => $deputy->id]);

    expect(unitApprovers($this->worker))->toBe(['Uma Unit', 'Dee Deputy', 'Dana Director']);
});

it('swaps reporting lines when another member becomes the head', function () {
    $this->unit->fresh()->update(['head_employer_id' => $this->worker->id]);

    expect($this->worker->fresh()->manager_id)->toBe($this->head->id)
        ->and($this->unitHead->fresh()->manager_id)->toBe($this->worker->id);
});

it('puts a supervisor inside the unit before its head', function () {
    $this->clerk->update(['reports_to_position_id' => ($supervisor = Position::create(['name' => ['en' => 'Supervisor']]))->id]);
    unitStaff('Sol Supervisor', $supervisor, $this->department, $this->unit);

    expect(unitApprovers($this->worker))->toBe(['Sol Supervisor', 'Uma Unit', 'Dana Director']);
});

it('never makes unit staff the default manager of people outside the unit', function () {
    $this->clerk->update(['reports_to_position_id' => $this->manager->id]);
    $outsider = unitStaff('Oli Outsider', $this->clerk, $this->department);

    expect($outsider->manager_id)->not->toBe($this->unitHead->id);
});

it('works out the department head, or uses the one chosen', function () {
    $managers = app(DefaultManagerService::class);
    expect($managers->departmentHead($this->department->fresh())->id)->toBe($this->head->id);

    $chosen = unitStaff('Cho Chosen', $this->clerk, $this->department);
    $this->department->fresh()->update(['head_employer_id' => $chosen->id]);

    expect($managers->departmentHead($this->department->fresh())->id)->toBe($chosen->id)
        ->and($this->unitHead->fresh()->manager_id)->toBe($chosen->id);

    $other = Department::factory()->create(['ministry_id' => $this->ministry->id]);
    $chosen->fresh()->update(['department_id' => $other->id]);

    expect($this->department->fresh()->head_employer_id)->toBeNull()
        ->and($this->unitHead->fresh()->manager_id)->toBe($this->head->id);
});

it('leaves the unit, and its headship, when the employee moves to another department', function () {
    $other = Department::factory()->create(['ministry_id' => $this->ministry->id]);
    $this->unitHead->fresh()->update(['department_id' => $other->id]);

    expect($this->unitHead->fresh()->unit_id)->toBeNull()
        ->and($this->unit->fresh()->head_employer_id)->toBeNull()
        ->and($this->worker->fresh()->manager_id)->toBe($this->head->id);
});

it('takes its staff and openings along when a unit moves', function () {
    $opening = JobPosition::factory()->create(['unit_id' => $this->unit->id]);
    expect($opening->department_id)->toBe($this->department->id)->and($opening->ministry_id)->toBe($this->ministry->id);

    $elsewhere = Department::factory()->create();
    $this->unit->fresh()->moveToDepartment($elsewhere);

    expect($this->worker->fresh())->department_id->toBe($elsewhere->id)->ministry_id->toBe($elsewhere->ministry_id)->unit_id->toBe($this->unit->id)
        ->and($opening->fresh())->department_id->toBe($elsewhere->id)->ministry_id->toBe($elsewhere->ministry_id)
        ->and($this->unit->fresh()->head_employer_id)->toBe($this->unitHead->id);
});

it('transfers an employee into and out of a unit', function () {
    $service = app(EmploymentActionService::class);
    $apply = function (array $to) use ($service): EmploymentAction {
        $action = EmploymentAction::create(['employer_id' => $this->worker->id, 'type' => EmploymentActionType::Transfer, 'status' => EmploymentActionStatus::Scheduled, 'effective_from' => today(), 'to_ministry_id' => $this->ministry->id, ...$to]);
        $service->processDue();

        return $action->fresh();
    };
    $other = Unit::factory()->create(['department_id' => $this->department->id]);

    expect($apply(['to_department_id' => $this->department->id, 'to_unit_id' => $other->id])->from_unit_id)->toBe($this->unit->id)
        ->and($this->worker->fresh()->unit_id)->toBe($other->id);

    $apply(['to_department_id' => $this->department->id]);
    expect($this->worker->fresh())->unit_id->toBeNull()->department_id->toBe($this->department->id);
});

it('counts unit colleagues for unit staff and the whole department for its head', function () {
    $outsider = unitStaff('Oli Outsider', $this->clerk, $this->department);
    $summary = app(LeaveSummaryService::class);

    expect($summary->colleaguesQuery($this->worker->fresh())->pluck('id')->all())->toBe([$this->unitHead->id])
        ->and($summary->colleaguesQuery($this->head->fresh())->pluck('id')->all())->toContain($this->worker->id, $outsider->id)
        ->and($summary->officeToday($this->worker->fresh())['unit'])->toBe('Payroll Unit')
        ->and($this->worker->fresh()->workplace())->toBe('Payroll Unit · Finance');
});

it('manages units on the Units page', function () {
    unitAdmin();
    $spare = unitStaff('Sky Spare', $this->clerk, $this->department);

    Livewire::test(CreateUnit::class)
        ->fillForm(['department_id' => $this->department->id, 'head_employer_id' => $spare->id, 'name' => ['en' => 'Audit Unit']])
        ->call('create')
        ->assertHasNoFormErrors();

    $audit = Unit::where('name->en', 'Audit Unit')->sole();
    expect($spare->fresh()->unit_id)->toBe($audit->id);

    $other = Department::factory()->create(['ministry_id' => $this->ministry->id]);
    Livewire::test(EditUnit::class, ['record' => $audit->id])
        ->fillForm(['department_id' => $other->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($spare->fresh()->department_id)->toBe($other->id)
        ->and($audit->fresh()->head_employer_id)->toBe($spare->id);

    Livewire::test(ListUnits::class)
        ->assertCanSeeTableRecords([$audit, $this->unit])
        ->assertActionHidden(TestAction::make('delete')->table($audit));
});

it('chooses the department head on the Departments page', function () {
    unitAdmin();
    $chosen = unitStaff('Cho Chosen', $this->clerk, $this->department);

    Livewire::test(EditDepartment::class, ['record' => $this->department->id])
        ->assertSee('Dana Director')
        ->assertActionHidden('delete')
        ->fillForm(['head_employer_id' => $chosen->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->department->fresh()->head_employer_id)->toBe($chosen->id);
});

it('adds, edits and removes units on the organization chart', function () {
    unitAdmin();

    $page = Livewire::test(OrganizationChart::class)
        ->assertSee('Payroll Unit')
        ->assertSee('Head: Uma Unit')
        ->callAction(TestAction::make('createUnit')->arguments(['department' => $this->department->id]), ['name' => ['en' => 'Audit Unit']])
        ->assertHasNoFormErrors();
    $audit = Unit::where('name->en', 'Audit Unit')->sole();

    $page->callAction(TestAction::make('editUnit')->arguments(['unit' => $audit->id]), ['name' => ['en' => 'Internal Audit Unit'], 'department_id' => $this->department->id])
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('deleteUnit')->arguments(['unit' => $this->unit->id]))
        ->callAction(TestAction::make('deleteDepartment')->arguments(['department' => $this->department->id]));
    expect($audit->fresh()->displayName())->toBe('Internal Audit Unit')->and($this->unit->fresh())->not->toBeNull();

    $page->callAction(TestAction::make('deleteUnit')->arguments(['unit' => $audit->id]));
    expect($audit->fresh())->toBeNull();
});

it('draws a team chart for a unit', function () {
    unitAdmin();

    $this->get(TeamChart::getUrl(['unit' => $this->unit->id]))->assertOk()->assertSee('Payroll Unit')->assertSee('Wes Worker')->assertDontSee('Dana Director');
    $this->get(TeamChart::getUrl(['department' => $this->department->id]))->assertOk()->assertSee('Whole department')->assertSee('Dana Director');
});

it('sets the unit and default manager on the employee form', function () {
    unitAdmin();
    $newcomer = unitStaff('Nat New', $this->clerk, $this->department);

    Livewire::test(EditEmployer::class, ['record' => $newcomer->id])
        ->fillForm(['unit_id' => $this->unit->id])
        ->assertFormSet(['manager_id' => $this->unitHead->id])
        ->fillForm(['department_id' => null])
        ->assertFormSet(['unit_id' => null])
        ->fillForm(['department_id' => $this->department->id])
        ->fillForm(['unit_id' => $this->unit->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($newcomer->fresh())->unit_id->toBe($this->unit->id)->manager_id->toBe($this->unitHead->id);
});

it('filters employees by unit', function (string $page) {
    unitAdmin();

    Livewire::test($page)
        ->filterTable('unit_id', $this->unit->id)
        ->assertCanSeeTableRecords([$this->worker, $this->unitHead])
        ->assertCanNotSeeTableRecords([$this->head]);
})->with(['employees' => [ListEmployers::class], 'employee report' => [EmployeeReport::class]]);

it('edits a leave chain that includes a unit head', function () {
    unitAdmin();

    Livewire::test(EditEmployer::class, ['record' => $this->worker->id])
        ->assertSeeInOrder(['Unit head', 'Head of Payroll Unit', 'Now: Uma Unit'])
        ->callAction(TestAction::make('editLeaveChain')->schemaComponent('leaveApprovalChain'))
        ->assertHasNoFormErrors();

    expect($this->worker->fresh()->leave_approval_chain[0])->toEqual(['type' => 'unit_head', 'unit_id' => $this->unit->id])
        ->and(unitApprovers($this->worker))->toBe(['Uma Unit', 'Dana Director']);
});

it('saves the unit on job openings and leave policy final approvers', function () {
    unitAdmin();
    $opening = JobPosition::factory()->create(['department_id' => $this->department->id]);

    Livewire::test(EditJobPosition::class, ['record' => $opening->slug])
        ->fillForm(['unit_id' => $this->unit->id])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($opening->fresh()->unit_id)->toBe($this->unit->id);

    unitLeave($this->worker);
    $policy = LeavePolicy::sole();
    Livewire::test(EditLeavePolicy::class, ['record' => $policy->id])
        ->fillForm(['final_approver' => LeavePolicy::FINAL_POSITION, 'final_position_id' => $this->manager->id, 'final_ministry_id' => $this->ministry->id])
        ->fillForm(['final_department_id' => $this->department->id])
        ->fillForm(['final_unit_id' => $this->unit->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $step = $policy->fresh()->finalStepFor($this->head);
    expect($this->chain->approversFor($step)->modelKeys())->toBe([$this->unitHead->id])
        ->and($policy->fresh()->finalApproverLabel())->toBe('Unit Manager · Payroll Unit');
});
