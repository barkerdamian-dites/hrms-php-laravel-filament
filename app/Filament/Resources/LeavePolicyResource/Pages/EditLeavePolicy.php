<?php

namespace App\Filament\Resources\LeavePolicyResource\Pages;

use App\Filament\Resources\LeavePolicyResource;
use App\Filament\Resources\LeavePolicyResource\LongServiceAction;
use Filament\Resources\Pages\EditRecord;

class EditLeavePolicy extends EditRecord
{
    protected static string $resource = LeavePolicyResource::class;

    protected function getHeaderActions(): array
    {
        return $this->getRecord()->leaveType?->isAnnual() ? [LongServiceAction::make()->record(null)] : [];
    }
}
