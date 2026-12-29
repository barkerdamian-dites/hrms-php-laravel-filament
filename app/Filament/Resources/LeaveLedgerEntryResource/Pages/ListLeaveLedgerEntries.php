<?php

namespace App\Filament\Resources\LeaveLedgerEntryResource\Pages;

use App\Filament\Resources\LeaveBalanceResource\AdjustBalanceAction;
use App\Filament\Resources\LeaveLedgerEntryResource;
use Filament\Resources\Pages\ListRecords;

class ListLeaveLedgerEntries extends ListRecords
{
    protected static string $resource = LeaveLedgerEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AdjustBalanceAction::forAnyone(),
        ];
    }
}
