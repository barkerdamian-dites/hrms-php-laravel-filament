<?php

namespace App\Filament\Resources\LeaveRequestResource\RelationManagers;

use App\Enums\ApprovalStatus;
use App\Models\LeaveRequestApproval;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The approval trail of a leave request. Steps are created from the leave policy when the request
 * is submitted and decided with the Approve / Reject buttons, so they are not edited by hand here.
 */
class ApprovalsRelationManager extends RelationManager
{
    protected static string $relationship = 'approvals';

    protected static ?string $title = 'Approval steps';

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['manager', 'assignedToUser', 'actionByUser', 'actionByEmployer']))
            ->defaultSort('step')
            ->paginated(false)
            ->emptyStateHeading('No approval steps')
            ->emptyStateDescription('Steps are created when the request is submitted.')
            ->columns([
                TextColumn::make('step'),
                TextColumn::make('approver')
                    ->label('Approver')
                    ->state(fn (LeaveRequestApproval $record): string => $record->approverLabel()),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (ApprovalStatus $state): string => $state->color())
                    ->formatStateUsing(fn (ApprovalStatus $state): string => $state->label()),
                TextColumn::make('decided_by')
                    ->label('Decided by')
                    ->state(fn (LeaveRequestApproval $record): ?string => $record->actionByEmployer?->getTranslation('full_name', 'en') ?? $record->actionByUser?->name)
                    ->placeholder('—'),
                TextColumn::make('action_at')
                    ->label('On')
                    ->dateTime('j M Y, H:i')
                    ->placeholder('—'),
                TextColumn::make('comment')
                    ->wrap()
                    ->placeholder('—'),
            ]);
    }
}
