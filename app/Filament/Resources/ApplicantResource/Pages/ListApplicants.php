<?php

namespace App\Filament\Resources\ApplicantResource\Pages;

use App\Enums\ApplicantStatus;
use App\Filament\Resources\ApplicantResource;
use App\Models\Applicant;
use App\Services\HiringWorkflowService;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListApplicants extends ListRecords
{
    protected static string $resource = ApplicantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $counts = Applicant::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $mine = app(HiringWorkflowService::class)->awaitingIdsFor(auth()->user());

        return [
            'all' => Tab::make('All'),
            'mine' => Tab::make('Needs my decision')
                ->badge(count($mine) ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereKey($mine)),
            ...collect(ApplicantStatus::cases())->mapWithKeys(fn (ApplicantStatus $status): array => [
                $status->value => Tab::make($status->label())
                    ->badge($counts[$status->value] ?? null)
                    ->badgeColor($status->color())
                    ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status)),
            ])->all(),
        ];
    }
}
