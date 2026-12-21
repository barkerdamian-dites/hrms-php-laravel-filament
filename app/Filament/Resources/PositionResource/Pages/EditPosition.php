<?php

namespace App\Filament\Resources\PositionResource\Pages;

use App\Filament\Resources\PositionResource;
use App\Services\PositionAccessService;
use Filament\Resources\Pages\EditRecord;

class EditPosition extends EditRecord
{
    protected static string $resource = PositionResource::class;

    /** Give or take away the position's access for everyone holding or acting in it. */
    protected function afterSave(): void
    {
        app(PositionAccessService::class)->syncPosition($this->getRecord());
    }
}
