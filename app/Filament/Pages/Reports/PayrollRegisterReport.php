<?php

namespace App\Filament\Pages\Reports;

use App\Enums\SalaryItemType;
use App\Filament\Concerns\HeadOfEstimates;
use App\Filament\Resources\UnitResource;
use App\Models\Employer;
use App\Models\EmployerCompensation;
use App\Models\SocialSecurityRule;
use App\Services\AllowanceService;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PayrollRegisterReport extends Page implements HasTable
{
    use HasPageShield;
    use InteractsWithTable;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Banknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Payroll Register';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Monthly Payroll Register';

    protected string $view = 'filament.pages.reports.report';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Employer::query()
                    ->whereHas('compensations', fn (Builder $q) => $q->running())
                    ->with([
                        'department',
                        'unit',
                        'ministry',
                        'position.allowances.allowance',
                        'allowances.allowance',
                        'activeActing.fromPosition.allowances.allowance',
                        'activeActing.previousCompensation',
                        'compensations' => fn ($q) => $q->running()->with('salaryStructure.items'),
                    ])
            )
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn ($record) => $record->getTranslation('full_name', 'en'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('department.name')
                    ->label('Department')
                    ->formatStateUsing(fn ($record) => $record->department?->getTranslation('name', 'en'))
                    ->sortable(),
                UnitResource::column(),
                TextColumn::make('ministry.name')
                    ->label('Ministry')
                    ->formatStateUsing(fn ($record) => $record->ministry?->getTranslation('name', 'en'))
                    ->sortable(),
                HeadOfEstimates::employeeColumn(),
                TextColumn::make('basic_salary')
                    ->label('Basic Salary')
                    ->getStateUsing(fn ($record) => $this->getActiveCompensation($record)?->basic_salary ?? 0)
                    ->numeric(decimalPlaces: 2)
                    ->sortable(query: fn (Builder $query, string $direction) => $query
                        ->addSelect(['basic_salary_sort' => EmployerCompensation::select('basic_salary')
                            ->whereColumn('employer_id', 'employers.id')
                            ->running()
                            ->whereDate('effective_from', '<=', today())
                            ->latest('effective_from')
                            ->latest('id')
                            ->limit(1)])
                        ->orderBy('basic_salary_sort', $direction)),
                TextColumn::make('allowances')
                    ->label('Allowances')
                    ->getStateUsing(fn ($record) => $this->calculateAllowances($record))
                    ->numeric(decimalPlaces: 2)
                    ->color('success'),
                TextColumn::make('total_earnings')
                    ->label('Other Earnings')
                    ->getStateUsing(fn ($record) => $this->calculateEarnings($record))
                    ->numeric(decimalPlaces: 2)
                    ->color('success'),
                TextColumn::make('total_deductions')
                    ->label('Deductions')
                    ->getStateUsing(fn ($record) => $this->calculateDeductions($record))
                    ->numeric(decimalPlaces: 2)
                    ->color('danger'),
                TextColumn::make('ss_employee')
                    ->label('SS (Employee)')
                    ->getStateUsing(fn ($record) => $this->calculateSS($record, 'employee'))
                    ->numeric(decimalPlaces: 2),
                TextColumn::make('ss_employer')
                    ->label('SS (Employer)')
                    ->getStateUsing(fn ($record) => $this->calculateSS($record, 'employer'))
                    ->numeric(decimalPlaces: 2),
                TextColumn::make('net_pay')
                    ->label('Net Pay')
                    ->getStateUsing(fn ($record) => $this->calculateNetPay($record))
                    ->numeric(decimalPlaces: 2)
                    ->weight('bold')
                    ->color('primary'),
                TextColumn::make('currency')
                    ->label('Currency')
                    ->getStateUsing(fn ($record) => $this->getActiveCompensation($record)?->currency_code ?? '—')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('department_id')
                    ->label('Department')
                    ->relationship('department', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                UnitResource::filter(),
                HeadOfEstimates::employeeFilter(),
            ])
            ->defaultSort('id');
    }

    private function getActiveCompensation(Employer $employer): ?EmployerCompensation
    {
        return EmployerCompensation::current($employer->compensations);
    }

    private function calculateAllowances(Employer $employer): float
    {
        $compensation = $this->getActiveCompensation($employer);

        return $compensation ? app(AllowanceService::class)->monthlyTotal($employer, (float) $compensation->basic_salary) : 0;
    }

    private function calculateEarnings(Employer $employer): float
    {
        return app(AllowanceService::class)->templateEarnings($this->getActiveCompensation($employer));
    }

    private function calculateDeductions(Employer $employer): float
    {
        $compensation = $this->getActiveCompensation($employer);
        if (! $compensation) {
            return 0;
        }

        $basic = (float) $compensation->basic_salary;
        $total = 0;

        foreach ($compensation->salaryStructure?->items ?? [] as $item) {
            if ($item->type === SalaryItemType::Deduction) {
                $total += (float) $item->calculateAmount($basic);
            }
        }

        return $total;
    }

    private function calculateSS(Employer $employer, string $side): float
    {
        $compensation = $this->getActiveCompensation($employer);
        if (! $compensation) {
            return 0;
        }

        $rule = SocialSecurityRule::where('ministry_id', $employer->ministry_id)
            ->whereNull('effective_to')
            ->first();

        if (! $rule) {
            return 0;
        }

        $basic = (float) $compensation->basic_salary;
        $percent = $side === 'employee' ? (float) $rule->employee_percent : (float) $rule->employer_percent;

        $amount = $basic * $percent / 100;

        if ($rule->cap_enabled && $amount > (float) $rule->cap_amount) {
            $amount = (float) $rule->cap_amount;
        }

        return $amount;
    }

    private function calculateNetPay(Employer $employer): float
    {
        $compensation = $this->getActiveCompensation($employer);
        if (! $compensation) {
            return 0;
        }

        $basic = (float) $compensation->basic_salary;
        $allowances = $this->calculateAllowances($employer);
        $earnings = $this->calculateEarnings($employer);
        $deductions = $this->calculateDeductions($employer);
        $ssEmployee = $this->calculateSS($employer, 'employee');

        return $basic + $allowances + $earnings - $deductions - $ssEmployee;
    }
}
