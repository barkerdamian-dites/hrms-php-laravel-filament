<?php

namespace App\Filament\Resources\HiringWorkflowResource\Pages;

use App\Filament\Resources\HiringWorkflowResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditHiringWorkflow extends EditRecord
{
    protected static string $resource = HiringWorkflowResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
