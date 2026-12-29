<?php

namespace App\Filament\Resources\LeaveBalanceResource\Pages;

use App\Filament\Resources\LeaveBalanceResource;
use Filament\Resources\Pages\ListRecords;

class ListLeaveBalances extends ListRecords
{
    protected static string $resource = LeaveBalanceResource::class;

    public function getSubheading(): string
    {
        return 'Live balances for the current leave year, the same as employees and approvers see. They follow the leave policies, approved leave and your adjustments.';
    }
}
