<?php

namespace App\Filament\Resources\JobPositionResource\Pages;

use App\Enums\JobPositionStatus;
use App\Filament\Resources\JobPositionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateJobPosition extends CreateRecord
{
    protected static string $resource = JobPositionResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (($data['status'] ?? null) === JobPositionStatus::Published->value || ($data['status'] ?? null) === JobPositionStatus::Published) {
            $data['published_at'] = now();
        }

        return $data;
    }
}
