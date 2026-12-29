<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Resources\LeaveBalanceResource\LeaveBalanceTable;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

class LeaveBalanceReport extends Page implements HasTable
{
    use HasPageShield;
    use InteractsWithTable;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Scale;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Leave Balances';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Leave Balance Report';

    protected string $view = 'filament.pages.reports.report';

    public function table(Table $table): Table
    {
        return LeaveBalanceTable::configure($table);
    }
}
