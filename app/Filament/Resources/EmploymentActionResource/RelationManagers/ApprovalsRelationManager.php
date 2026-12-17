<?php

namespace App\Filament\Resources\EmploymentActionResource\RelationManagers;

use App\Enums\ApprovalStatus;
use App\Models\EmploymentActionApproval;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApprovalsRelationManager extends RelationManager
{
    protected static string $relationship = 'approvals';

    protected static ?string $title = 'Approval Chain';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['role', 'user', 'manager', 'actionByUser', 'actionByEmployer']))
            ->columns([
                TextColumn::make('step')->label('#'),
                TextColumn::make('name')->label('Step')->description(fn (EmploymentActionApproval $record): string => $record->approverLabel()),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (ApprovalStatus $state): string => $state->color())
                    ->formatStateUsing(fn (ApprovalStatus $state): string => $state->label()),
                TextColumn::make('decided_by')
                    ->label('Decided by')
                    ->state(fn (EmploymentActionApproval $record): ?string => $record->decidedByLabel())
                    ->placeholder('—'),
                TextColumn::make('action_at')->label('When')->dateTime()->placeholder('—'),
                TextColumn::make('comment')->wrap()->placeholder('—'),
            ])
            ->defaultSort('step')
            ->paginated(false);
    }
}
