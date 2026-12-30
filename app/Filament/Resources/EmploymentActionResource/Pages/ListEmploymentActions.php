<?php

namespace App\Filament\Resources\EmploymentActionResource\Pages;

use App\Enums\ApprovalStatus;
use App\Enums\ApproverType;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\RoleScope;
use App\Filament\Resources\EmploymentActionResource;
use App\Models\EmploymentAction;
use App\Services\RoleApprovers;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListEmploymentActions extends ListRecords
{
    protected static string $resource = EmploymentActionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(array_map(
                fn (EmploymentActionType $type) => EmploymentActionResource::requestAction($type, choosesEmployee: true),
                EmploymentActionType::cases(),
            ))
                ->label('New employment action')
                ->icon(Heroicon::Plus)
                ->button(),
        ];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'mine' => Tab::make('Needs my approval')
                ->icon(Heroicon::InboxArrowDown)
                ->badge(fn (): ?int => $this->awaitingMe(EmploymentAction::query())->count() ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $this->awaitingMe($query)),
            'pending' => Tab::make('Awaiting approval')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', EmploymentActionStatus::Pending)),
            'scheduled' => Tab::make('Scheduled')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', EmploymentActionStatus::Scheduled)),
            'in_effect' => Tab::make('In effect')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', EmploymentActionStatus::InEffect)),
            'closed' => Tab::make('Completed & closed')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', [EmploymentActionStatus::Completed, EmploymentActionStatus::Rejected, EmploymentActionStatus::Cancelled])),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return $this->awaitingMe(EmploymentAction::query())->exists() ? 'mine' : 'pending';
    }

    /** Pending actions whose current step the signed-in user can decide. */
    private function awaitingMe(Builder $query): Builder
    {
        $user = auth()->user();
        $isSuperAdmin = $user?->hasRole(Utils::getSuperAdminName()) ?? false;
        $roleIds = $user?->roles->pluck('id')->all() ?? [];
        $places = $user ? app(RoleApprovers::class)->placesOf($user) : ['ministries' => [], 'departments' => []];

        return $query
            ->where('status', EmploymentActionStatus::Pending)
            ->whereHas('approvals', fn (Builder $approvals) => $approvals
                ->where('status', ApprovalStatus::Pending)
                ->whereRaw('step = (select min(a.step) from employment_action_approvals a where a.employment_action_id = employment_action_approvals.employment_action_id and a.status = ?)', [ApprovalStatus::Pending->value])
                ->when(! $isSuperAdmin, fn (Builder $approvals) => $approvals->where(fn (Builder $approvals) => $approvals
                    ->where(fn (Builder $approvals) => $approvals
                        ->where('approver_type', ApproverType::Role)
                        ->whereIn('role_id', $roleIds)
                        ->where(fn (Builder $approvals) => $approvals
                            ->where('role_scope', RoleScope::Anyone)
                            ->orWhereIn('department_id', $places['departments'])
                            ->orWhere(fn (Builder $approvals) => $approvals->whereNull('department_id')->whereIn('ministry_id', $places['ministries']))))
                    ->orWhere(fn (Builder $approvals) => $approvals->where('approver_type', ApproverType::User)->whereIn('user_id', $user?->coveredUserIds() ?? []))
                    ->orWhere(fn (Builder $approvals) => $approvals->where('approver_type', ApproverType::DirectManager)->whereIn('manager_employer_id', $user?->managerEmployerIds() ?? []))))
            )
            ->when(! $isSuperAdmin && $user?->employer, fn (Builder $query) => $query->where('employer_id', '!=', $user->employer->id));
    }
}
