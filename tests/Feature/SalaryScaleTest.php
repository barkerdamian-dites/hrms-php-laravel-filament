<?php

use App\Enums\CompensationReason;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\PayBasis;
use App\Enums\ScaleAmountPeriod;
use App\Filament\Pages\SalaryProgressionSettingsPage;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\EmployerResource\RelationManagers\CompensationsRelationManager;
use App\Filament\Resources\SalaryScaleResource;
use App\Filament\Resources\SalaryScaleResource\Pages\ListSalaryScales;
use App\Filament\Resources\SalaryScaleResource\Pages\ViewSalaryScale;
use App\Models\ApprovalWorkflow;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\SalaryScale;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\EmploymentActionService;
use App\Services\SalaryScaleFileReader;
use App\Services\SalaryScaleService;
use App\Settings\SalaryProgressionSettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2027-01-10');

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($this->admin);

    $this->structure = SalaryStructure::create(['name' => 'Standard', 'default_currency_code' => 'USD', 'is_active' => true]);
    $this->active = EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->suspended = EmploymentStatus::create(['code' => 'suspended', 'name' => ['en' => 'Suspended']]);
    $this->department = Department::factory()->create();
    $this->position = Position::create(['name' => ['en' => 'Officer'], 'default_salary_grade' => 'G2']);
    $this->director = Position::create(['name' => ['en' => 'Director'], 'default_salary_grade' => 'G3']);

    // Grade G1 starts at 1000, G2 at 2000, G3 at 3000; each step adds 100, steps 1–9.
    $this->scale = makeScale('Scale 2026', '2026-01-01', 0);
    $this->service = app(SalaryScaleService::class);
    $this->employee = scaleStaff('Sam Staff');
    $this->service->place($this->employee, 'G2', 3, Carbon::parse('2026-01-01'));
});

afterEach(fn () => Carbon::setTestNow());

function makeScale(string $name, string $from, float $raise): SalaryScale
{
    $points = [];

    foreach (['G1' => 1000, 'G2' => 2000, 'G3' => 3000] as $grade => $base) {
        foreach (range(1, 9) as $step) {
            $points[] = ['grade' => $grade, 'step' => $step, 'amount' => ($base + ($step - 1) * 100) + $raise];
        }
    }

    return app(SalaryScaleService::class)->createScale(['name' => $name, 'effective_from' => $from, 'currency_code' => 'USD', 'amount_period' => ScaleAmountPeriod::Monthly], $points);
}

function scaleStaff(string $name, string $hired = '2024-03-01'): Employer
{
    return Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => str($name)->slug().'@example.com',
        'phone_number_1' => '+964 75'.fake()->unique()->numerify('########'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => test()->department->id,
        'ministry_id' => test()->department->ministry_id,
        'position_id' => test()->position->id,
        'employment_status_id' => test()->active->id,
        'hire_date' => $hired,
    ]);
}

function currentPay(Employer $employer): array
{
    $compensation = $employer->compensations()->whereNull('effective_to')->latest('effective_from')->latest('id')->first();

    return [(float) $compensation->basic_salary, $compensation->salary_grade, $compensation->salary_step, $compensation->effective_from->toDateString()];
}

function progressionSettings(array $values): void
{
    $settings = app(SalaryProgressionSettings::class);

    foreach ($values as $key => $value) {
        $settings->{$key} = $value;
    }

    $settings->save();
}

it('reads a scale with grades in rows and steps in columns', function () {
    $rows = [
        ['Government Salary Scale 2027', '', ''],
        ['Grade', 'Step 1', 'Step 2', 'Step 3'],
        ['G1', '1,000.00', '$1,100', '1200'],
        ['G2', '2000', '2100', ''],
        ['', '', '', ''],
    ];

    $parsed = app(SalaryScaleFileReader::class)->interpret($rows);

    expect($parsed['grades'])->toBe(['G1', 'G2'])
        ->and($parsed['max_step'])->toBe(3)
        ->and($parsed['points'])->toHaveCount(5)
        ->and($parsed['points'][1])->toBe(['grade' => 'G1', 'step' => 2, 'amount' => 1100.0]);
});

it('reads a numbered header row and a file without any header', function () {
    $reader = app(SalaryScaleFileReader::class);

    expect($reader->interpret([['Grade', '1', '2'], ['A', '500', '550']])['points'])
        ->toBe([['grade' => 'A', 'step' => 1, 'amount' => 500.0], ['grade' => 'A', 'step' => 2, 'amount' => 550.0]])
        ->and($reader->interpret([['1', '500', '550'], ['2', '600', '650']])['grades'])->toBe(['1', '2']);
});

it('reads an uploaded xlsx file', function () {
    $path = tempnam(sys_get_temp_dir(), 'scale').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Grade</t></si><si><t>G1</t></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1"><v>1</v></c><c r="C1"><v>2</v></c></row>'
        .'<row r="2"><c r="A2" t="s"><v>1</v></c><c r="B2"><v>1500.5</v></c><c r="C2"><v>1600</v></c></row>'
        .'</sheetData></worksheet>');
    $zip->close();

    $parsed = app(SalaryScaleFileReader::class)->read($path);

    expect($parsed['points'])->toBe([['grade' => 'G1', 'step' => 1, 'amount' => 1500.5], ['grade' => 'G1', 'step' => 2, 'amount' => 1600.0]]);
});

it('pays the scale amount for the grade and step', function () {
    expect($this->employee->fresh()->pay_basis)->toBe(PayBasis::Scale)
        ->and(currentPay($this->employee))->toBe([2200.0, 'G2', 3, '2026-01-01']);
});

it('moves employees up a step in their increment month, once', function () {
    $other = scaleStaff('June Joiner');
    $other->update(['increment_month' => 6]);
    $this->service->place($other, 'G1', 1, Carbon::parse('2026-01-01'));

    expect($this->service->processIncrements(today()))->toBe(['incremented' => 1, 'held' => 0])
        ->and(currentPay($this->employee))->toBe([2300.0, 'G2', 4, '2027-01-01'])
        ->and($this->employee->fresh()->salary_step)->toBe(4)
        ->and(currentPay($other))->toBe([1000.0, 'G1', 1, '2026-01-01'])
        ->and($this->service->processIncrements(today()->addDay()))->toBe(['incremented' => 0, 'held' => 0]);
});

it('does nothing while progression is frozen', function () {
    progressionSettings(['progression_frozen' => true]);

    expect($this->service->processIncrements(today())['incremented'])->toBe(0)
        ->and($this->employee->fresh()->salary_step)->toBe(3);
});

it('holds employees at the top step and passes over chosen statuses and new hires', function () {
    $top = scaleStaff('Tia Top');
    $this->service->place($top, 'G1', 9, Carbon::parse('2026-01-01'));
    $newHire = scaleStaff('Nina New', '2027-01-05');
    $this->service->place($newHire, 'G1', 1, Carbon::parse('2027-01-05'));
    $this->employee->update(['employment_status_id' => $this->suspended->id]);
    progressionSettings(['skip_employment_status_ids' => [$this->suspended->id]]);

    expect($this->service->processIncrements(today()))->toBe(['incremented' => 0, 'held' => 1])
        ->and($top->fresh()->salary_step)->toBe(9)
        ->and($newHire->fresh()->salary_step)->toBe(1)
        ->and($this->employee->fresh()->salary_step)->toBe(3);
});

it('leaves contract workers alone', function () {
    $contract = scaleStaff('Carl Contract');
    $contract->compensations()->create(['salary_structure_id' => $this->structure->id, 'currency_code' => 'USD', 'basic_salary' => 4321, 'effective_from' => '2026-01-01']);

    $this->service->processIncrements(today());

    expect($contract->fresh()->pay_basis)->toBe(PayBasis::Contract)
        ->and((float) $contract->compensations()->sole()->basic_salary)->toBe(4321.0);
});

it('moves everyone onto a revised scale when it starts', function () {
    progressionSettings(['default_increment_month' => 7]);
    $revised = makeScale('Scale 2027', '2027-01-01', 50);

    expect($this->service->applyDueRevisions(today()))->toBe(1)
        ->and(currentPay($this->employee))->toBe([2250.0, 'G2', 3, '2027-01-01'])
        ->and($revised->fresh()->applied_at)->not->toBeNull()
        ->and($this->service->applyDueRevisions(today()))->toBe(0);
});

it('keeps the substantive step moving during an acting appointment and pays it afterwards', function () {
    $workflow = ApprovalWorkflow::factory()->forType(EmploymentActionType::Acting)->create();
    $workflow->steps()->create(['step' => 1, 'name' => 'Admin', 'approver_type' => 'role', 'role_id' => Role::first()->id]);
    $actions = app(EmploymentActionService::class);

    $acting = $actions->submit($this->employee, EmploymentActionType::Acting, [
        'effective_from' => '2026-12-01',
        'effective_to' => '2027-02-28',
        'to_position_id' => $this->director->id,
        'salary_grade' => 'G3',
        'salary_step' => 1,
    ]);
    $actions->approve($acting->approvals()->first(), $this->admin);

    expect($acting->fresh()->status)->toBe(EmploymentActionStatus::InEffect);

    $this->service->processIncrements(today());

    expect($this->employee->fresh()->salary_step)->toBe(4)
        ->and((float) $this->employee->compensations()->whereDate('effective_from', '2026-12-01')->value('basic_salary'))->toBe(3000.0);

    Carbon::setTestNow('2027-03-01');
    $actions->processDue();

    expect(currentPay($this->employee))->toBe([2300.0, 'G2', 4, '2027-03-01']);
});

it('promotes onto a new grade from the scale', function () {
    $workflow = ApprovalWorkflow::factory()->forType(EmploymentActionType::Promotion)->create();
    $workflow->steps()->create(['step' => 1, 'name' => 'Admin', 'approver_type' => 'role', 'role_id' => Role::first()->id]);

    Livewire::test(CompensationsRelationManager::class, ['ownerRecord' => $this->employee, 'pageClass' => EditEmployer::class])
        ->mountAction(TestAction::make('request_promotion')->table())
        ->assertSchemaStateSet(['salary_basis' => PayBasis::Scale->value, 'salary_grade' => 'G2', 'salary_step' => 3])
        ->setActionData(['to_position_id' => $this->director->id])
        ->assertSchemaStateSet(['salary_grade' => 'G3', 'salary_step' => 1])
        ->setActionData(['effective_from' => '2027-01-10', 'reason' => 'Appointed director'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $action = EmploymentAction::sole();
    app(EmploymentActionService::class)->approve($action->approvals()->first(), $this->admin);

    expect((float) $action->fresh()->basic_salary)->toBe(3000.0)
        ->and($this->employee->fresh()->only(['salary_grade', 'salary_step']))->toBe(['salary_grade' => 'G3', 'salary_step' => 1])
        ->and(currentPay($this->employee))->toBe([3000.0, 'G3', 1, '2027-01-10'])
        ->and($this->employee->compensations()->latest('id')->first()->change_reason)->toBe(CompensationReason::EmploymentAction);
});

it('sets a scale salary or a contract salary from the compensation history', function () {
    $table = Livewire::test(CompensationsRelationManager::class, ['ownerRecord' => $this->employee, 'pageClass' => EditEmployer::class]);

    $table->callAction(TestAction::make('setSalary')->table(), [
        'pay_basis' => PayBasis::Scale->value,
        'effective_from' => '2027-02-01',
        'salary_grade' => 'G1',
        'salary_step' => 5,
    ])->assertHasNoFormErrors();

    expect(currentPay($this->employee))->toBe([1400.0, 'G1', 5, '2027-02-01']);

    $table->callAction(TestAction::make('setSalary')->table(), [
        'pay_basis' => PayBasis::Contract->value,
        'effective_from' => '2027-03-01',
        'salary_structure_id' => $this->structure->id,
        'currency_code' => 'USD',
        'basic_salary' => 5000,
    ])->assertHasNoFormErrors();

    expect(currentPay($this->employee))->toBe([5000.0, null, null, '2027-03-01'])
        ->and($this->employee->fresh()->pay_basis)->toBe(PayBasis::Contract);
});

it('uploads a scale file and shows it as a grid', function () {
    Carbon::setTestNow(); // Livewire's temporary upload signature needs the real clock.

    $file = UploadedFile::fake()->createWithContent('scale.csv', "Grade,Step 1,Step 2\nA1,1500,1600\nA2,1700,1800\n");

    Livewire::test(ListSalaryScales::class)
        ->mountAction('upload')
        ->fillForm(['name' => 'Scale 2028', 'effective_from' => '2028-01-01', 'currency_code' => 'USD'])
        ->fillForm(['file' => $file])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $scale = SalaryScale::where('name', 'Scale 2028')->sole();

    expect($scale->matrix())->toBe(['A1' => [1 => 1500.0, 2 => 1600.0], 'A2' => [1 => 1700.0, 2 => 1800.0]])
        ->and($scale->max_step)->toBe(2);

    Livewire::test(ViewSalaryScale::class, ['record' => $scale->id])
        ->assertSuccessful()
        ->assertSee('Upcoming')
        ->assertSet('stepCount', 2)
        ->assertSet('rows', [
            ['grade' => 'A1', 'amounts' => ['1500', '1600']],
            ['grade' => 'A2', 'amounts' => ['1700', '1800']],
        ]);
});

it('saves the progression settings', function () {
    Livewire::test(SalaryProgressionSettingsPage::class)
        ->fillForm([
            'progression_frozen' => true,
            'default_increment_month' => 4,
            'skip_employment_status_ids' => [$this->suspended->id],
            'skip_acting' => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(SalaryProgressionSettings::class)->refresh();

    expect($settings->progression_frozen)->toBeTrue()
        ->and($settings->default_increment_month)->toBe(4)
        ->and($settings->skip_employment_status_ids)->toBe([$this->suspended->id]);
});

it('edits amounts, grades and steps directly in the grid', function () {
    Livewire::test(ViewSalaryScale::class, ['record' => $this->scale->id])
        ->assertSet('stepCount', 9)
        ->assertSet('rows.1.amounts.2', '2200')
        ->set('rows.1.amounts.2', '2,250.50')
        ->call('addGrade')
        ->set('rows.3.grade', 'G4')
        ->set('rows.3.amounts.0', '4000')
        ->call('addStep')
        ->set('rows.0.amounts.9', '1950')
        ->call('saveGrid')
        ->assertHasNoErrors()
        ->assertNotified('Salary scale saved')
        ->assertSet('stepCount', 10);

    $scale = $this->scale->fresh();

    expect($scale->amountFor('G2', 3))->toBe(2250.5)
        ->and($scale->amountFor('G4', 1))->toBe(4000.0)
        ->and($scale->amountFor('G4', 2))->toBeNull()
        ->and($scale->amountFor('G1', 10))->toBe(1950.0)
        ->and($scale->max_step)->toBe(10);
});

it('removes grades and steps and rejects bad cells', function () {
    Livewire::test(ViewSalaryScale::class, ['record' => $this->scale->id])
        ->call('removeGrade', 0)
        ->call('removeStep')
        ->set('rows.0.amounts.0', 'abc')
        ->set('rows.1.grade', 'G2')
        ->call('saveGrid')
        ->assertHasErrors(['rows.0.amounts.0', 'rows.0.grade', 'rows.1.grade'])
        ->set('rows.0.amounts.0', '2000')
        ->set('rows.1.grade', 'G3')
        ->call('saveGrid')
        ->assertHasNoErrors();

    $scale = $this->scale->fresh();

    expect($scale->grades())->toBe(['G2', 'G3'])
        ->and($scale->max_step)->toBe(8)
        ->and($scale->amountFor('G2', 9))->toBeNull();
});

it('fills the grid from a block pasted from a spreadsheet', function () {
    Livewire::test(ViewSalaryScale::class, ['record' => $this->scale->id])
        ->call('pasteBlock', 2, -1, "G3\t3100\t3200\nG5\t5000\t5100\r\n")
        ->assertSet('rows.2.amounts.0', '3100')
        ->assertSet('rows.3.grade', 'G5')
        ->assertSet('rows.3.amounts.1', '5100')
        ->call('pasteBlock', 0, 8, "1900\t2000")
        ->assertSet('stepCount', 10)
        ->assertSet('rows.0.amounts.9', '2000')
        ->call('saveGrid')
        ->assertHasNoErrors();

    expect($this->scale->fresh()->amountFor('G5', 2))->toBe(5100.0);
});

it('shows the grid read-only to people who cannot change scales', function () {
    $hrRole = Role::create(['name' => 'HR Manager', 'guard_name' => 'web']);
    foreach (['ViewAny:SalaryScale', 'View:SalaryScale'] as $permission) {
        $hrRole->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }
    $hr = User::factory()->create();
    $hr->assignRole($hrRole);
    $this->actingAs($hr);

    Livewire::test(ViewSalaryScale::class, ['record' => $this->scale->id])
        ->assertSuccessful()
        ->assertSee('2,200.00')
        ->assertDontSee('Save changes')
        ->call('saveGrid')
        ->assertForbidden();
});

it('pays a twelfth of the amount when the scale lists annual salaries', function () {
    $annual = app(SalaryScaleService::class)->createScale(
        ['name' => 'Annual 2027', 'effective_from' => '2027-01-01', 'currency_code' => 'XCD', 'amount_period' => ScaleAmountPeriod::Annual],
        [['grade' => 'G2', 'step' => 3, 'amount' => 30000], ['grade' => 'G2', 'step' => 4, 'amount' => 31000]],
    );

    expect($this->service->applyDueRevisions(today()))->toBe(1)
        ->and(currentPay($this->employee))->toBe([2500.0, 'G2', 3, '2027-01-01'])
        ->and(SalaryScaleResource::amountLabel('G2', 4))
        ->toBe('Monthly basic salary: EC$2,583.33 (EC$31,000.00 a year, Annual 2027)');

    $this->service->processIncrements(today());

    expect(currentPay($this->employee))->toBe([2583.33, 'G2', 4, '2027-01-01'])
        ->and($annual->fresh()->amountFor('G2', 4))->toBe(31000.0);
});
