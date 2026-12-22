<?php

namespace App\Filament\Resources\ApplicantResource\Pages;

use App\Filament\Resources\ApplicantResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditApplicant extends EditRecord
{
    protected static string $resource = ApplicantResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->full_name;
    }

    protected function getHeaderActions(): array
    {
        $refresh = fn () => $this->getRecord()->load('approvals');

        return [
            ApplicantResource::approveAction()->after($refresh),
            ApplicantResource::acceptAction()->after($refresh),
            ApplicantResource::startWorkflowAction()->after($refresh),
            ApplicantResource::rejectAction()->after($refresh),
            Actions\ActionGroup::make([
                ApplicantResource::previewResumeAction(),
                ApplicantResource::previewCoverLetterAction(),
                ApplicantResource::downloadResumeAction(),
                ApplicantResource::downloadCoverLetterAction(),
            ])->label('Files')->icon(Heroicon::PaperClip)->color('gray')->button(),
            ApplicantResource::convertToEmployeeAction(),
            Actions\DeleteAction::make(),
        ];
    }
}
