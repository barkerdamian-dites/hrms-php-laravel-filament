<?php

namespace App\Filament\Resources\EmployerResource\Pages\Concerns;

use App\Enums\PayBasis;
use App\Models\Employer;
use App\Services\SalaryScaleService;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use LogicException;

trait PlacesOnSalaryScale
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function clearScaleFieldsForContract(array $data): array
    {
        if (($data['pay_basis'] ?? null) === PayBasis::Contract->value || ($data['pay_basis'] ?? null) === PayBasis::Contract) {
            $data['salary_grade'] = null;
            $data['salary_step'] = null;
        }

        return $data;
    }

    protected function startScaleSalary(Employer $employer, CarbonInterface $from): void
    {
        if ($employer->pay_basis !== PayBasis::Scale || blank($employer->salary_grade) || blank($employer->salary_step)) {
            return;
        }

        try {
            app(SalaryScaleService::class)->place($employer, $employer->salary_grade, $employer->salary_step, $from);
        } catch (LogicException $exception) {
            Notification::make()
                ->warning()
                ->title('Saved, but no salary was set')
                ->body($exception->getMessage())
                ->persistent()
                ->send();
        }
    }
}
