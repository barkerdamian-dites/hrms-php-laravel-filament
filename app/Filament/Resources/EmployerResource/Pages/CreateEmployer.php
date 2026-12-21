<?php

namespace App\Filament\Resources\EmployerResource\Pages;

use App\Filament\Resources\EmployerResource;
use App\Filament\Resources\EmployerResource\Pages\Concerns\PlacesOnSalaryScale;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployer extends CreateRecord
{
    use PlacesOnSalaryScale;

    protected static string $resource = EmployerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->clearScaleFieldsForContract($data);
    }

    protected function afterCreate(): void
    {
        $this->startScaleSalary($this->record, $this->record->hire_date);
    }
}
