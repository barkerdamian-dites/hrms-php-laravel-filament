<?php

namespace App\Filament\Pages;

use App\Models\EmploymentStatus;
use App\Services\SalaryScaleService;
use App\Settings\SalaryProgressionSettings;
use BackedEnum;
use BezhanSalleh\FilamentShield\Support\Utils;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class SalaryProgressionSettingsPage extends SettingsPage
{
    use HasPageShield {
        canAccess as protected hasPagePermission;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::ArrowTrendingUp;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll & Compensation';

    protected static ?string $navigationLabel = 'Salary Progression';

    protected static ?string $title = 'Salary Progression';

    protected static ?int $navigationSort = 3;

    protected static string $settings = SalaryProgressionSettings::class;

    public static function canAccess(): bool
    {
        $user = Filament::auth()?->user();

        return $user?->hasRole(Utils::getSuperAdminName()) || static::hasPagePermission();
    }

    /** @return array<int, string> */
    public static function monthOptions(): array
    {
        return collect(range(1, 12))->mapWithKeys(fn (int $month): array => [$month => now()->month($month)->startOfMonth()->format('F')])->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Yearly step increments')
                    ->description('Employees on the salary scale move up one step each year in their increment month, from the 1st of that month, until they reach the scale\'s top step.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('progression_frozen')
                            ->label('Freeze progression')
                            ->helperText('While frozen, nobody moves up a step. Turning it off again does not back-pay the months that were missed.')
                            ->columnSpanFull(),
                        Select::make('default_increment_month')
                            ->label('Default increment month')
                            ->native(false)
                            ->options(static::monthOptions())
                            ->required()
                            ->helperText('Used for every employee who has no increment month of their own.'),
                    ]),
                Section::make('Who is passed over')
                    ->description('Employees who have left (terminated or resigned) are always passed over.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('skip_employment_status_ids')
                            ->label('Employment statuses that get no increment')
                            ->multiple()
                            ->native(false)
                            ->options(fn (): array => EmploymentStatus::query()
                                ->whereNotIn('code', SalaryScaleService::LEFT_STATUS_CODES)
                                ->get()
                                ->mapWithKeys(fn (EmploymentStatus $status): array => [$status->id => $status->getTranslation('name', app()->getLocale()) ?: $status->code])
                                ->all())
                            ->helperText('For example Suspended or Probation.'),
                        Toggle::make('skip_acting')
                            ->label('Hold increments while acting')
                            ->helperText('Otherwise the employee\'s own step still moves up while they act, and the new step is paid when the acting appointment ends.')
                            ->inline(false),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runNow')
                ->label('Run increments now')
                ->icon(Heroicon::Play)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Applies any scale revision that has started and moves up everyone whose increment month is this month and who has not moved yet. This runs automatically every night.')
                ->action(function (SalaryScaleService $service): void {
                    $revised = $service->applyDueRevisions(today());
                    $result = $service->processIncrements(today());

                    Notification::make()
                        ->success()
                        ->title("{$result['incremented']} employees moved up a step")
                        ->body("{$result['held']} held at the top step or while acting. {$revised} salaries updated for a scale revision.")
                        ->send();
                }),
        ];
    }
}
