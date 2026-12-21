<?php

use App\Enums\ApproverType;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Filament\Resources\EmploymentActionResource;
use App\Filament\Resources\PositionResource\Pages\EditPosition;
use App\Models\ApprovalWorkflow;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmployerCompensation;
use App\Models\EmploymentAction;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\EmploymentActionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2027-03-01');

    $this->service = app(EmploymentActionService::class);
    $this->active = EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->department = Department::factory()->create();

    $this->hrRole = Role::create(['name' => 'hr_officer', 'guard_name' => 'web']);
    $this->financeRole = Role::create(['name' => 'finance_approver', 'guard_name' => 'web']);
    $this->staffRole = Role::create(['name' => 'staff_portal', 'guard_name' => 'web']);
    $this->hr = User::factory()->create();
    $this->hr->assignRole($this->hrRole);

    $this->standardPay = SalaryStructure::create(['name' => 'Standard', 'default_currency_code' => 'XCD', 'is_active' => true]);
    $this->directorPay = SalaryStructure::create(['name' => 'Director package', 'default_currency_code' => 'XCD', 'is_active' => true]);

    $this->officer = Position::create(['name' => ['en' => 'Officer']]);
    $this->officer->roles()->attach($this->staffRole);
    $this->director = Position::create(['name' => ['en' => 'Director'], 'salary_structure_id' => $this->directorPay->id]);
    $this->director->roles()->attach($this->financeRole);

    $this->holder = actingStaff('Dana Director', $this->director, null);
    $this->deputy = actingStaff('Erin Deputy', $this->officer, $this->holder);
    $this->teamMember = actingStaff('Tom Team', $this->officer, $this->holder);

    $this->deputyLogin = User::factory()->create();
    $this->deputy->update(['user_id' => $this->deputyLogin->id]);
    $this->holderLogin = User::factory()->create();
    $this->holder->update(['user_id' => $this->holderLogin->id]);

    ApprovalWorkflow::factory()->forType(EmploymentActionType::Acting)->withRoleStep($this->hrRole)->create();
});

afterEach(fn () => Carbon::setTestNow());

function actingStaff(string $name, Position $position, ?Employer $manager): Employer
{
    $employer = Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => str($name)->slug().'@example.com',
        'phone_number_1' => '+1 264 '.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => test()->department->id,
        'ministry_id' => test()->department->ministry_id,
        'position_id' => $position->id,
        'manager_id' => $manager?->id,
        'employment_status_id' => test()->active->id,
        'hire_date' => '2024-01-01',
    ]);

    $employer->compensations()->create([
        'salary_structure_id' => test()->standardPay->id,
        'currency_code' => 'XCD',
        'basic_salary' => 5000,
        'effective_from' => '2026-01-01',
    ]);

    return $employer;
}

/** Submit and approve an acting appointment for the deputy as Director, covering the holder. */
function deputyActsAsDirector(array $data = []): EmploymentAction
{
    $action = test()->service->submit(test()->deputy, EmploymentActionType::Acting, [
        'effective_from' => '2027-03-01',
        'effective_to' => '2027-03-31',
        'to_position_id' => test()->director->id,
        'acting_for_employer_id' => test()->holder->id,
        ...$data,
    ]);

    test()->service->approve($action->approvals[0], test()->hr);

    return $action->fresh();
}

function payOn(Employer $employer, string $date): ?EmployerCompensation
{
    return $employer->compensations()
        ->whereDate('effective_from', '<=', $date)
        ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
        ->latest('effective_from')
        ->first();
}

/** A transfer for a team member, waiting on their direct manager (the Director). */
function pendingTeamTransfer(): EmploymentAction
{
    ApprovalWorkflow::factory()->forType(EmploymentActionType::Transfer)->withManagerThenRole(test()->hrRole)->create();

    return test()->service->submit(test()->teamMember, EmploymentActionType::Transfer, [
        'effective_from' => '2027-04-01',
        'to_ministry_id' => test()->department->ministry_id,
        'to_department_id' => test()->department->id,
    ]);
}

it('gives the acting employee the position\'s system access for the acting period only', function () {
    expect($this->deputyLogin->fresh()->hasRole('staff_portal'))->toBeTrue()
        ->and($this->deputyLogin->fresh()->hasRole('finance_approver'))->toBeFalse();

    $action = deputyActsAsDirector();

    expect($action->status)->toBe(EmploymentActionStatus::InEffect)
        ->and($this->deputyLogin->fresh()->hasRole('finance_approver'))->toBeTrue()
        ->and($this->deputyLogin->fresh()->hasRole('staff_portal'))->toBeTrue();

    Carbon::setTestNow('2027-04-01');
    $this->service->processDue();

    expect($this->deputyLogin->fresh()->hasRole('finance_approver'))->toBeFalse()
        ->and($this->deputyLogin->fresh()->hasRole('staff_portal'))->toBeTrue();
});

it('never removes a role that was given by hand', function () {
    $this->deputyLogin->assignRole($this->financeRole);

    deputyActsAsDirector();
    Carbon::setTestNow('2027-04-01');
    $this->service->processDue();

    expect($this->deputyLogin->fresh()->hasRole('finance_approver'))->toBeTrue();
});

it('takes position access away while suspended or when the login is unlinked', function () {
    expect($this->holderLogin->fresh()->hasRole('finance_approver'))->toBeTrue();

    $this->holder->update(['employment_status_id' => EmploymentStatus::create(['code' => 'suspended', 'name' => ['en' => 'Suspended']])->id]);
    expect($this->holderLogin->fresh()->hasRole('finance_approver'))->toBeFalse();

    $this->holder->update(['employment_status_id' => $this->active->id]);
    expect($this->holderLogin->fresh()->hasRole('finance_approver'))->toBeTrue();

    $this->holder->update(['user_id' => null]);
    expect($this->holderLogin->fresh()->hasRole('finance_approver'))->toBeFalse();
});

it('lets the acting employee decide approvals sent to the person they cover, alongside the holder', function () {
    $transfer = pendingTeamTransfer();
    $step = $transfer->approvals[0];

    expect($step->approver_type)->toBe(ApproverType::DirectManager)
        ->and($this->service->canDecide($step, $this->deputy))->toBeFalse();

    deputyActsAsDirector();

    expect($this->service->canDecide($step->fresh(), $this->deputy->fresh()))->toBeTrue()
        ->and($this->service->canDecide($step->fresh(), $this->holder))->toBeTrue()
        ->and($this->service->canDecide($step->fresh(), $this->deputyLogin->fresh()))->toBeTrue();

    $this->service->approve($step->fresh(), $this->deputy->fresh(), 'Covering for Dana');
    expect($transfer->fresh()->approvals[0]->action_by_employer_id)->toBe($this->deputy->id);

    $second = pendingTeamTransfer();
    Carbon::setTestNow('2027-04-01');
    $this->service->processDue();

    expect($this->service->canDecide($second->approvals[0], $this->deputy->fresh()))->toBeFalse();
});

it('does not let the acting employee approve their own actions', function () {
    deputyActsAsDirector();
    ApprovalWorkflow::factory()->forType(EmploymentActionType::Transfer)->withManagerThenRole($this->hrRole)->create();

    $own = $this->service->submit($this->deputy->fresh(), EmploymentActionType::Transfer, [
        'effective_from' => '2027-04-01',
        'to_ministry_id' => $this->department->ministry_id,
        'to_department_id' => $this->department->id,
    ]);

    expect($own->approvals[0]->manager_employer_id)->toBe($this->holder->id)
        ->and($this->service->canDecide($own->approvals[0], $this->deputy->fresh()))->toBeFalse()
        ->and($this->service->canDecide($own->approvals[0], $this->holder))->toBeTrue();
});

it('lets the acting employee\'s login decide steps assigned to the covered person\'s login', function () {
    $workflow = ApprovalWorkflow::factory()->forType(EmploymentActionType::Promotion)->create();
    $workflow->steps()->create(['step' => 1, 'name' => 'Director', 'approver_type' => ApproverType::User, 'user_id' => $this->holderLogin->id]);

    $promotion = $this->service->submit($this->teamMember, EmploymentActionType::Promotion, [
        'effective_from' => '2027-04-01',
        'to_position_id' => $this->director->id,
    ]);

    expect($this->service->canDecide($promotion->approvals[0], $this->deputyLogin->fresh()))->toBeFalse();

    deputyActsAsDirector();

    expect($this->service->canDecide($promotion->approvals[0], $this->deputyLogin->fresh()))->toBeTrue();
});

it('pays the acting position\'s allowances with the acting salary, then restores the employee\'s own pay', function () {
    deputyActsAsDirector(['salary_structure_id' => $this->standardPay->id, 'currency_code' => 'XCD', 'basic_salary' => 7000]);

    expect(payOn($this->deputy, '2027-03-15'))
        ->basic_salary->toEqual(7000)
        ->salary_structure_id->toBe($this->directorPay->id);

    Carbon::setTestNow('2027-04-01');
    $this->service->processDue();

    expect(payOn($this->deputy, '2027-04-01'))
        ->basic_salary->toEqual(5000)
        ->salary_structure_id->toBe($this->standardPay->id);
});

it('switches to the acting position\'s allowances even when no new salary is given', function () {
    deputyActsAsDirector();

    expect(payOn($this->deputy, '2027-03-15'))
        ->basic_salary->toEqual(5000)
        ->salary_structure_id->toBe($this->directorPay->id);

    Carbon::setTestNow('2027-04-01');
    $this->service->processDue();

    expect(payOn($this->deputy, '2027-04-01')->salary_structure_id)->toBe($this->standardPay->id);
});

it('fills in the position\'s holder as the person being covered', function () {
    expect(EmploymentActionResource::positionHolderFor($this->deputy, $this->director))->toBe($this->holder->id)
        ->and(EmploymentActionResource::positionHolderFor($this->holder, $this->director))->toBeNull();
});

it('gives access to current holders when a position\'s roles are changed', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);

    Livewire::test(EditPosition::class, ['record' => $this->officer->id])
        ->fillForm(['roles' => [$this->staffRole->id, $this->hrRole->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->deputyLogin->fresh()->hasRole('hr_officer'))->toBeTrue();

    Livewire::test(EditPosition::class, ['record' => $this->officer->id])
        ->fillForm(['roles' => []])
        ->call('save');

    expect($this->deputyLogin->fresh()->hasRole('hr_officer'))->toBeFalse()
        ->and($this->deputyLogin->fresh()->hasRole('staff_portal'))->toBeFalse();
});
