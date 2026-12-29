<?php

namespace App\Filament\Resources\EmployerResource\RelationManagers;

use App\Enums\EmploymentActionType;
use App\Filament\Resources\EmploymentActionResource;
use App\Models\EmploymentAction;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmploymentActionsRelationManager extends RelationManager
{
    protected static string $relationship = 'employmentActions';

    protected static ?string $title = 'Employment Actions';

    protected static BackedEnum|string|null $icon = Heroicon::ArrowsUpDown;

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['approvals.role', 'approvals.user', 'approvals.manager', 'toPosition', 'toDepartment', 'toUnit']))
            ->columns([
                TextColumn::make('type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('details')
                    ->state(fn (EmploymentAction $record): string => collect([
                        $record->toPosition?->getTranslation('name', 'en'),
                        $record->toUnit?->displayName(),
                        $record->toDepartment?->displayName(),
                        $record->basic_salary !== null ? 'Salary '.number_format((float) $record->basic_salary, 2).' '.$record->currency_code : null,
                        $record->pay_percentage !== null ? $record->pay_percentage.'% pay' : null,
                    ])->filter()->implode(' · ') ?: '—')
                    ->wrap(),
                TextColumn::make('effective_from')->label('Start')->date(),
                TextColumn::make('effective_to')->label('End')->date()->placeholder('—'),
                TextColumn::make('waiting_on')
                    ->label('Waiting on')
                    ->state(fn (EmploymentAction $record): ?string => $record->currentApproval()?->approverLabel())
                    ->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->headerActions(array_map(
                fn (EmploymentActionType $type): Action => EmploymentActionResource::requestAction($type),
                EmploymentActionType::cases(),
            ))
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon(Heroicon::ArrowTopRightOnSquare)
                    ->url(fn (EmploymentAction $record): string => EmploymentActionResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
