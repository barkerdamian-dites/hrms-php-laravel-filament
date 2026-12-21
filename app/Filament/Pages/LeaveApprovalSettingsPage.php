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
    use HasPageShield;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::CheckBadge;

    protected static string|UnitEnum|null $navigationGroup = 'Leave Management';

    protected static ?string $navigationLabel = 'Leave Approvals';

    protected static ?string $title = 'Leave Approval Settings';

    protected static ?int $navigationSort = 90;

    protected static string $settings = LeaveApprovalSettings::class;

    public static function canAccess(): bool
    {
        $user = Filament::auth()?->user();

        return $user?->hasRole(Utils::getSuperAdminName()) || parent::canAccess();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Final approver')
                    ->description('Every employee\'s default leave approval chain is their managers up to the head of their department (or ministry), then this final approver. An employee\'s chain can be changed on their employee page, under Leave Approval.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('final_role_id')
                            ->label('Final approval')
                            ->native(false)
                            ->options(fn (): array => static::roleOptions())
                            ->helperText('Anyone with this role can give final approval. Give the role to a position (e.g. Permanent Secretary) so whoever holds or acts in it can approve.'),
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
