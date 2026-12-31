<?php

namespace App\Filament\Resources\EmployerResource\Pages;

use App\Filament\Resources\EmployerResource;
use App\Filament\Resources\EmployerResource\Pages\Concerns\PlacesOnSalaryScale;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditEmployer extends EditRecord
{
    use PlacesOnSalaryScale;

    protected static string $resource = EmployerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->clearScaleFieldsForContract($data);
    }

    protected function afterSave(): void
    {
        if ($this->record->wasChanged(['pay_basis', 'salary_grade', 'salary_step'])) {
            $this->startScaleSalary($this->record, today());
        }

        // Saving may have linked or created their login; without this a second save would unlink it.
        $this->refreshFormData(['user_id']);
    }
}
