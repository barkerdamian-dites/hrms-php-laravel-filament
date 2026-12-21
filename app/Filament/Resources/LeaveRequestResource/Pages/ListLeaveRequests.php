<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLeaveRequests extends ListRecords
{
    protected static string $resource = LeaveRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $waiting = LeaveRequestResource::awaitingQuery(LeaveRequestResource::getEloquentQuery(), auth()->user())->count();

        return [
            'mine' => Tab::make('Waiting for me')
                ->badge($waiting ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => LeaveRequestResource::awaitingQuery($query, auth()->user())),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return LeaveRequestResource::awaitingQuery(LeaveRequestResource::getEloquentQuery(), auth()->user())->exists() ? 'mine' : 'all';
    }
}
