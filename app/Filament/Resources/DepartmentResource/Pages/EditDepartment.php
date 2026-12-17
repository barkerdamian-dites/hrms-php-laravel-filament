<?php

namespace App\Filament\Resources\DepartmentResource\Pages;

use App\Filament\Resources\DepartmentResource;
use App\Models\Department;
use App\Models\Ministry;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDepartment extends EditRecord
{
    protected static string $resource = DepartmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn (Department $record): bool => ! $record->employers()->exists()),
        ];
    }

    /**
     * @param  Department  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $ministryId = (int) $data['ministry_id'];
        unset($data['ministry_id']);

        $record->update($data);
        $record->moveToMinistry(Ministry::findOrFail($ministryId));

        return $record;
    }
}
