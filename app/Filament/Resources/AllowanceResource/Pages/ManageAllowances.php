<?php

namespace App\Filament\Resources\AllowanceResource\Pages;

use App\Filament\Resources\AllowanceResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageAllowances extends ManageRecords
{
    protected static string $resource = AllowanceResource::class;

    public function getSubheading(): string
    {
        return 'The kinds of allowance you pay. Choose who gets them on each position, and make exceptions under Pay on the employee.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
