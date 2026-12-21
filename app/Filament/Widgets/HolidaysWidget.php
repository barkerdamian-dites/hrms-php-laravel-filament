<?php

namespace App\Filament\Widgets;

use App\Models\Holiday;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class HolidaysWidget extends TableWidget
{
    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Holiday::query()->whereDate('date', '>=', today())->orderBy('date')->limit(5))
            ->columns([
                TextColumn::make('date')
                    ->date('D, j M Y'),
                TextColumn::make('name')
                    ->formatStateUsing(fn (Holiday $record): string => $record->getTranslation('name', app()->getLocale(), useFallbackLocale: true)),
                TextColumn::make('when')
                    ->label('')
                    ->state(fn (Holiday $record): string => $record->date->isToday() ? 'Today' : $record->date->diffForHumans(today(), ['syntax' => 1, 'parts' => 1]).' away')
                    ->badge()
                    ->color('gray'),
            ])
            ->emptyStateHeading('No upcoming holidays')
            ->paginated(false);
    }

    protected function getHeading(): ?string
    {
        return 'Upcoming holidays';
    }
}
