<?php

namespace App\Filament\Resources\JobPositionResource\Pages;

use App\Enums\JobPositionStatus;
use App\Filament\Resources\JobPositionResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditJobPosition extends EditRecord
{
    protected static string $resource = JobPositionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            JobPositionResource::publishAction()->after(fn () => $this->refreshFormData(['status'])),
            JobPositionResource::closeAction()->after(fn () => $this->refreshFormData(['status'])),
            JobPositionResource::viewOnCareersSiteAction(),
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $isPublishing = ($data['status'] ?? null) === JobPositionStatus::Published->value
            || ($data['status'] ?? null) === JobPositionStatus::Published;

        if ($isPublishing && $this->getRecord()->published_at === null) {
            $data['published_at'] = now();
        }

        return $data;
    }
}
