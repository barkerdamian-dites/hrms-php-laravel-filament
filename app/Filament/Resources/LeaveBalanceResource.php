<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveBalanceResource\LeaveBalanceTable;
use App\Filament\Resources\LeaveBalanceResource\Pages;
use App\Models\LeaveBalances;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Read only: balances are worked out from the leave policies, hiring dates and approved leave.
 */
class LeaveBalanceResource extends Resource
{
    /** Kept for its permissions; the figures shown are live, not the stored snapshots. */
    protected static ?string $model = LeaveBalances::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::DocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Leave Management';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Leave Balances';

    protected static ?string $modelLabel = 'Leave Balance';

    protected static ?string $pluralModelLabel = 'Leave Balances';

    public static function table(Table $table): Table
    {
        return LeaveBalanceTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveBalances::route('/'),
        ];
    }
}
