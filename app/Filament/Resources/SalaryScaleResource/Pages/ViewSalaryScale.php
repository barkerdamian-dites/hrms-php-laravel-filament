<?php

namespace App\Filament\Resources\SalaryScaleResource\Pages;

use App\Filament\Resources\SalaryScaleResource;
use App\Models\SalaryScale;
use App\Services\SalaryScaleService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewSalaryScale extends ViewRecord
{
    protected static string $resource = SalaryScaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->applyAction(),
            $this->replaceAmountsAction(),
            Actions\EditAction::make(),
        ];
    }

    private function applyAction(): Actions\Action
    {
        return Actions\Action::make('apply')
            ->label('Apply to employees')
            ->icon(Heroicon::UserGroup)
            ->authorize(fn (SalaryScale $record): bool => auth()->user()->can('update', $record))
            ->visible(fn (SalaryScale $record): bool => SalaryScaleResource::statusLabel($record) === 'In force')
            ->requiresConfirmation()
            ->modalDescription(fn (SalaryScale $record): string => 'Everyone on the salary scale is paid this version\'s amount for their grade and step from '.$record->effective_from->toFormattedDateString().'. This also happens automatically overnight when a new version comes into force.')
            ->action(function (SalaryScale $record): void {
                $count = app(SalaryScaleService::class)->applyRevision($record);

                Notification::make()->success()->title("Salary updated for {$count} employees")->send();
            });
    }

    private function replaceAmountsAction(): Actions\Action
    {
        return Actions\Action::make('replaceAmounts')
            ->label('Replace amounts from file')
            ->icon(Heroicon::ArrowUpTray)
            ->color('gray')
            ->authorize(fn (SalaryScale $record): bool => auth()->user()->can('update', $record))
            ->modalDescription('Every grade and amount on this scale is replaced by the file\'s contents. Salaries already paid are not changed until the scale is applied.')
            ->schema([SalaryScaleResource::fileUpload()])
            ->action(function (array $data, SalaryScale $record, Actions\Action $action): void {
                $parsed = SalaryScaleResource::readUpload($data);

                if ($parsed === null) {
                    $action->halt();
                }

                app(SalaryScaleService::class)->replacePoints($record, $parsed['points']);
                $this->refreshFormData(['max_step']);

                Notification::make()->success()->title('Amounts replaced')->body(count($parsed['grades']).' grades, steps 1–'.$parsed['max_step'].'.')->send();
            });
    }
}
