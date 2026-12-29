<?php

namespace App\Filament\Resources\LeaveLedgerEntryResource\Pages;

use App\Filament\Resources\LeaveBalanceResource\AdjustBalanceAction;
use App\Filament\Resources\LeaveLedgerEntryResource;
use Filament\Resources\Pages\ListRecords;

class ListLeaveLedgerEntries extends ListRecords
{
    protected static string $resource = LeaveLedgerEntryResource::class;

    public function getSubheading(): string
    {
        return 'A history of leave taken and changed. Only adjustments and expiries can be edited; the rest is there for reference.';
    }

    protected function getHeaderActions(): array
    {
        return [
            AdjustBalanceAction::forAnyone(),
        ];
    }
}
