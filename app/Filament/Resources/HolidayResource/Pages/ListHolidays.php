<?php

namespace App\Filament\Resources\HolidayResource\Pages;

use App\Filament\Resources\HolidayResource;
use App\Models\Holiday;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListHolidays extends ManageRecords
{
    protected static string $resource = HolidayResource::class;

    protected ?string $subheading = 'Public holidays are days off for every government worker.';

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Add holiday')
                ->modalHeading('Add holiday')
                ->modalWidth('lg')
                ->modalSubmitActionLabel('Add')
                ->createAnotherAction(fn (Actions\Action $action): Actions\Action => $action->label('Add & add another'))
                ->successNotificationTitle('Holiday added'),
        ];
    }

    /** @return array<string, Tab> One tab per year. */
    public function getTabs(): array
    {
        return collect(HolidayResource::yearOptions())
            ->sort()
            ->mapWithKeys(fn (string $year): array => [$year => Tab::make($year)
                ->badge(Holiday::whereYear('date', (int) $year)->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereYear('date', (int) $year))])
            ->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return (string) today()->year;
    }
}
