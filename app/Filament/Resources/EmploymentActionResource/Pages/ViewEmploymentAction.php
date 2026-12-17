<?php

namespace App\Filament\Resources\EmploymentActionResource\Pages;

use App\Filament\Resources\EmploymentActionResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEmploymentAction extends ViewRecord
{
    protected static string $resource = EmploymentActionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EmploymentActionResource::approveAction()->after(fn () => $this->refreshRecord()),
            EmploymentActionResource::rejectAction()->after(fn () => $this->refreshRecord()),
            EmploymentActionResource::endEarlyAction()->after(fn () => $this->refreshRecord()),
            EmploymentActionResource::cancelAction()->after(fn () => $this->refreshRecord()),
        ];
    }

    private function refreshRecord(): void
    {
        $this->record->refresh();
        $this->record->unsetRelation('approvals');
        $this->dispatch('$refresh');
    }
}
