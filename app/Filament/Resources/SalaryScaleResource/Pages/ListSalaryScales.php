<?php

namespace App\Filament\Resources\SalaryScaleResource\Pages;

use App\Filament\Resources\SalaryScaleResource;
use Filament\Resources\Pages\ListRecords;

class ListSalaryScales extends ListRecords
{
    protected static string $resource = SalaryScaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SalaryScaleResource::newVersionAction(),
            SalaryScaleResource::uploadAction(),
        ];
    }
}
