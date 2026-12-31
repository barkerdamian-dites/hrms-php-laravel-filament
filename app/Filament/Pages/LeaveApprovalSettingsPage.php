<?php

namespace App\Filament\Pages;

use App\Settings\LeaveApprovalSettings;
use BackedEnum;
use BezhanSalleh\FilamentShield\Support\Utils;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use UnitEnum;

class LeaveApprovalSettingsPage extends SettingsPage
{
    use HasPageShield {
        canAccess as protected hasPagePermission;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::CheckBadge;

    protected static string|UnitEnum|null $navigationGroup = 'Leave Management';

    protected static ?string $navigationLabel = 'Leave Approvals';

    protected static ?string $title = 'Leave Approval Settings';

    protected static ?int $navigationSort = 90;

    protected static string $settings = LeaveApprovalSettings::class;

    public static function canAccess(): bool
    {
        $user = Filament::auth()?->user();

        return $user?->hasRole(Utils::getSuperAdminName()) || static::hasPagePermission();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('When nobody can approve')
                    ->description('Each employee\'s leave goes through their own chain (the head of their unit if they are in one, then managers up to the head of their department or ministry), then the final approver set on each leave policy. If nobody can give the top approval (the head\'s post is vacant with nobody acting, nobody has the final role, or the employee has no manager), the request goes to this approver instead of being approved automatically.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('fallback_role_id')
                            ->label('Fallback approver')
                            ->native(false)
                            ->options(fn (): array => static::roleOptions())
                            ->helperText('Anyone with this role can approve these requests. Super admins can always approve.'),
                    ]),
            ]);
    }

    /** @return array<int, string> */
    private static function roleOptions(): array
    {
        return Role::query()
            ->where('name', '!=', Utils::getSuperAdminName())
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Role $role): array => [$role->id => Str::headline($role->name)])
            ->all();
    }
}
