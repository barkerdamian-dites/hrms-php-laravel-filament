<?php

namespace App\Filament\Resources\HiringWorkflowResource\Pages;

use App\Filament\Resources\HiringWorkflowResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListHiringWorkflows extends ListRecords
{
    protected static string $resource = HiringWorkflowResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
