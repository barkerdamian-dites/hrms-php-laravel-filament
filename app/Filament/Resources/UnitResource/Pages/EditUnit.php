<?php

namespace App\Filament\Resources\UnitResource\Pages;

use App\Filament\Resources\UnitResource;
use App\Models\Department;
use App\Models\Unit;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn (Unit $record): bool => $record->isDeletable()),
        ];
    }

    /**
     * @param  Unit  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $departmentId = (int) $data['department_id'];
        unset($data['department_id']);

        $record->moveToDepartment(Department::findOrFail($departmentId));
        $record->update($data);

        return $record;
    }
}
