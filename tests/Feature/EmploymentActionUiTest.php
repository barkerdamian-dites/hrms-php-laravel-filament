<?php

use App\Enums\ApproverType;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Filament\Employee\Pages\TeamApprovals;
use App\Filament\Pages\OrganizationChart;
use App\Filament\Pages\TeamChart;
use App\Filament\Resources\ApprovalWorkflowResource\Pages\CreateApprovalWorkflow;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\EmployerResource\RelationManagers\CompensationsRelationManager;
use App\Filament\Resources\EmploymentActionResource;
use App\Filament\Resources\EmploymentActionResource\Pages\ListEmploymentActions;
use App\Filament\Resources\EmploymentActionResource\Pages\ViewEmploymentAction;
use App\Filament\Resources\EmploymentActionResource\RelationManagers\ApprovalsRelationManager;
use App\Models\ApprovalWorkflow;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Models\EmploymentAction;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\EmploymentActionService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($this->admin);

    $this->structure = SalaryStructure::create(['name' => 'Standard', 'default_currency_code' => 'USD', 'is_active' => true]);
    EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->department = Department::factory()->create();
    $this->position = Position::create(['name' => ['en' => 'Officer']]);
    $this->senior = Position::create(['name' => ['en' => 'Senior Officer']]);
    $this->manager = uiStaff($this->department, null, 'Mona Manager');
    $this->employee = uiStaff($this->department, $this->manager, 'Eli Employee');
    $this->employee->compensations()->create([
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 1000,
        'effective_from' => '2026-01-01',
    ]);
});

function uiStaff(Department $department, ?Employer $manager, string $name): Employer
{
    return Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => str($name)->slug().'@example.com',
        'phone_number_1' => '+964 75'.fake()->unique()->numerify('########'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => $department->id,
        'ministry_id' => $department->ministry_id,
        'position_id' => test()->position->id,
        'manager_id' => $manager?->id,
        'employment_status_id' => EmploymentStatus::where('code', 'active')->value('id'),
        'hire_date' => '2024-01-01',
    ]);
}

function managerThenAdminWorkflow(EmploymentActionType $type): ApprovalWorkflow
{
    $workflow = ApprovalWorkflow::factory()->forType($type)->create();
    $workflow->steps()->createMany([
        ['step' => 1, 'name' => 'Line manager', 'approver_type' => ApproverType::DirectManager],
        ['step' => 2, 'name' => 'Final approval', 'approver_type' => ApproverType::Role, 'role_id' => Role::first()->id],
    ]);

    return $workflow;
}

function compensationsTable(): Testable
{
    return Livewire::test(CompensationsRelationManager::class, [
        'ownerRecord' => test()->employee,
        'pageClass' => EditEmployer::class,
    ]);
}

it('requests a promotion from the compensation history', function () {
    managerThenAdminWorkflow(EmploymentActionType::Promotion);

    compensationsTable()
        ->assertActionVisible(TestAction::make('request_promotion')->table())
        ->callAction(TestAction::make('request_promotion')->table(), [
            'effective_from' => today()->addMonth()->toDateString(),
            'to_position_id' => $this->senior->id,
            'salary_structure_id' => $this->structure->id,
            'currency_code' => 'USD',
            'basic_salary' => 1500,
            'reason' => 'Excellent appraisal',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $action = EmploymentAction::sole();

    expect($action->type)->toBe(EmploymentActionType::Promotion)
        ->and($action->status)->toBe(EmploymentActionStatus::Pending)
        ->and((float) $action->basic_salary)->toBe(1500.0)
        ->and($action->approvals)->toHaveCount(2);
});

it('requires the new salary for a promotion and a pay percentage for a suspension', function () {
    managerThenAdminWorkflow(EmploymentActionType::Promotion);
    managerThenAdminWorkflow(EmploymentActionType::Suspension);

    compensationsTable()
        ->callAction(TestAction::make('request_promotion')->table(), ['to_position_id' => $this->senior->id, 'basic_salary' => null])
        ->assertHasFormErrors(['basic_salary' => 'required']);

    compensationsTable()
        ->callAction(TestAction::make('request_suspension')->table(), ['pay_percentage' => 150, 'reason' => 'Investigation'])
        ->assertHasFormErrors(['pay_percentage' => 'max']);

    expect(EmploymentAction::count())->toBe(0);
});

it('refuses to submit when no approval workflow exists', function () {
    compensationsTable()
        ->callAction(TestAction::make('request_transfer')->table(), [
            'to_ministry_id' => $this->department->ministry_id,
            'to_department_id' => $this->department->id,
        ])
        ->assertNotified('Could not submit');

    expect(EmploymentAction::count())->toBe(0);
});

it('lets the direct manager approve from the employee portal, then an admin from the list', function () {
    managerThenAdminWorkflow(EmploymentActionType::Promotion);
    $action = app(EmploymentActionService::class)->submit($this->employee, EmploymentActionType::Promotion, [
        'effective_from' => today()->toDateString(),
        'to_position_id' => $this->senior->id,
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 1500,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->manager, 'employer');

    Livewire::test(TeamApprovals::class)
        ->assertCanSeeTableRecords([$action])
        ->callAction(TestAction::make('approve')->table($action), ['comment' => 'Supported'])
        ->assertNotified();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs($this->admin);

    Livewire::test(ListEmploymentActions::class)
        ->assertCanSeeTableRecords([$action])
        ->callAction(TestAction::make('approve')->table($action), ['comment' => 'Approved'])
        ->assertNotified();

    expect($action->fresh()->status)->toBe(EmploymentActionStatus::Completed)
        ->and($this->employee->fresh()->position_id)->toBe($this->senior->id);

    $this->get(EmploymentActionResource::getUrl('view', ['record' => $action]))->assertOk();

    Livewire::test(ApprovalsRelationManager::class, ['ownerRecord' => $action->fresh(), 'pageClass' => ViewEmploymentAction::class])
        ->assertSee('Line manager')
        ->assertSee('Supported')
        ->assertSee('Mona Manager');
});

it('hides team approvals from employees who manage nobody', function () {
    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->employee, 'employer');

    expect(TeamApprovals::shouldRegisterNavigation())->toBeFalse();

    $this->actingAs($this->manager, 'employer');

    expect(TeamApprovals::shouldRegisterNavigation())->toBeTrue();
});

it('defines an approval workflow with ordered steps', function () {
    $hr = Role::create(['name' => 'HR Manager', 'guard_name' => 'web']);

    Livewire::test(CreateApprovalWorkflow::class)
        ->fillForm([
            'name' => 'Termination approval',
            'action_type' => EmploymentActionType::Termination->value,
            'is_active' => true,
            'steps' => [
                ['name' => 'Line manager', 'approver_type' => ApproverType::DirectManager->value],
                ['name' => 'HR', 'approver_type' => ApproverType::Role->value, 'role_id' => $hr->id],
                ['name' => 'Director General', 'approver_type' => ApproverType::User->value, 'user_id' => $this->admin->id],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $workflow = ApprovalWorkflow::sole();

    expect($workflow->steps->pluck('name')->all())->toBe(['Line manager', 'HR', 'Director General'])
        ->and($workflow->steps->pluck('step')->all())->toBe([1, 2, 3])
        ->and($workflow->steps[1]->role_id)->toBe($hr->id)
        ->and($workflow->steps[2]->user_id)->toBe($this->admin->id);
});

it('shows a department\'s reporting lines as a chart', function () {
    $this->get(TeamChart::getUrl(['department' => $this->department->id]))
        ->assertOk()
        ->assertSeeInOrder(['Mona Manager', '1 direct report', 'Eli Employee']);

    $this->get(TeamChart::getUrl(['ministry' => $this->department->ministry_id]))
        ->assertOk()
        ->assertSee('Eli Employee')
        ->assertSee($this->department->displayName());

    $this->get(TeamChart::getUrl())->assertNotFound();
});

it('links ministries and departments on the organization chart to their team charts', function () {
    Livewire::test(OrganizationChart::class)
        ->assertSee(TeamChart::getUrl(['department' => $this->department->id]), escape: false)
        ->assertSee(TeamChart::getUrl(['ministry' => $this->department->ministry_id]), escape: false);
});

it('changes a manager by dragging and refuses loops', function () {
    $newManager = uiStaff($this->department, null, 'Nadia New');

    Livewire::withQueryParams(['department' => $this->department->id])
        ->test(TeamChart::class)
        ->callAction(TestAction::make('changeManager')->arguments(['employee' => $this->employee->id, 'manager' => $newManager->id]))
        ->assertNotified('Manager changed');

    expect($this->employee->fresh()->manager_id)->toBe($newManager->id);

    Livewire::withQueryParams(['department' => $this->department->id])
        ->test(TeamChart::class)
        ->callAction(TestAction::make('changeManager')->arguments(['employee' => $newManager->id, 'manager' => $this->employee->id]))
        ->assertNotified('That would create a loop');

    expect($newManager->fresh()->manager_id)->toBeNull();

    Livewire::withQueryParams(['department' => $this->department->id])
        ->test(TeamChart::class)
        ->callAction(TestAction::make('changeManager')->arguments(['employee' => $this->employee->id, 'manager' => null]));

    expect($this->employee->fresh()->manager_id)->toBeNull();
});

it('requests a transfer to a post directly under a ministry, with no department', function () {
    managerThenAdminWorkflow(EmploymentActionType::Transfer);
    $ministry = Ministry::factory()->create();

    compensationsTable()
        ->callAction(TestAction::make('request_transfer')->table(), [
            'to_ministry_id' => $ministry->id,
            'to_department_id' => null,
        ])
        ->assertHasNoFormErrors();

    expect(EmploymentAction::sole())->to_ministry_id->toBe($ministry->id)->to_department_id->toBeNull();
});

it('shows staff directly under a ministry on the organization and team charts', function () {
    $ministry = $this->department->ministry;
    $secretary = Employer::create([
        'full_name' => ['en' => 'Pat Secretary'],
        'genre' => 'female',
        'email' => 'pat@example.com',
        'phone_number_1' => '+964 7512345678',
        'date_of_birth' => '1980-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => null,
        'ministry_id' => $ministry->id,
        'position_id' => Position::create(['name' => ['en' => 'Permanent Secretary']])->id,
        'employment_status_id' => EmploymentStatus::where('code', 'active')->value('id'),
        'hire_date' => '2020-01-01',
    ]);
    $this->manager->update(['manager_id' => $secretary->id, 'manager_set_manually' => true]);

    Livewire::test(OrganizationChart::class)
        ->assertSee('Ministry office')
        ->assertSee('Pat Secretary')
        ->assertSee(TeamChart::getUrl(['ministry' => $ministry->id, 'office' => 1]));

    Livewire::withQueryParams(['ministry' => $ministry->id, 'office' => 1])
        ->test(TeamChart::class)
        ->assertSee('Pat Secretary')
        ->assertDontSee('Mona Manager');

    Livewire::withQueryParams(['ministry' => $ministry->id])
        ->test(TeamChart::class)
        ->assertSee('Pat Secretary')
        ->assertSee('Mona Manager')
        ->assertSee('Ministry office');
});
