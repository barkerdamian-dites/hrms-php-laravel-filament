<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Services\PositionAccessService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        app(PositionAccessService::class)->syncAfterForm($this->getRecord(), array_filter(Arr::wrap($this->data['roles'] ?? [])));
    }
}
