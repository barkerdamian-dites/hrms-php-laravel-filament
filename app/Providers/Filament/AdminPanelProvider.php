<?php

namespace App\Providers\Filament;

use App\Filament\Auth\ChoosePassword;
use App\Filament\Auth\NoAccess;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EditProfile;
use App\Http\Middleware\ExplainMissingAccess;
use App\Http\Middleware\RequireOwnPassword;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Actions\Action;
use Filament\Enums\GlobalSearchPosition;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_END,
            fn (): View => view('filament.pages.footer-admin-panel'),
        );

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->colors([
                'primary' => Color::Taupe,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->authMiddleware([RequireOwnPassword::class], isPersistent: true)
            ->authMiddleware([ExplainMissingAccess::class])
            ->authenticatedRoutes(fn () => Route::get('/no-access', NoAccess::class)->name('auth.no-access'))
            ->authenticatedRoutes(fn () => Route::get('/choose-password', ChoosePassword::class)->name('auth.choose-password'))
            ->sidebarCollapsibleOnDesktop(true)
            ->maxContentWidth(Width::Full)
            ->spa(true)
            ->unsavedChangesAlerts()
            ->font('Noto Kufi Arabic')
            ->userMenuItems([
                'profile' => Action::make('profile')
                    ->label('Edit Profile & Settings')
                    ->url('/admin/edit-profile')
                    ->visible(fn (): bool => EditProfile::canAccess())
                    ->icon('heroicon-s-pencil-square'),
                'logout' => fn (Action $action) => $action
                    ->label('Log out')
                    ->icon('heroicon-s-arrow-left-start-on-rectangle')
                    ->color('danger'),
            ])
            ->favicon(asset('favicon.ico'))
            ->revealablePasswords(true)
            ->brandName(config('app.name'))
            ->navigationGroups([
                NavigationGroup::make('Main')
                    ->collapsible(false),
                NavigationGroup::make('Employees')
                    ->collapsible(false),
                NavigationGroup::make('Recruitment')
                    ->collapsible(false),
                NavigationGroup::make('Organization')
                    ->collapsible(false),
                NavigationGroup::make('Leave Management')
                    ->collapsible(false),
                NavigationGroup::make('Attendance')
                    ->collapsible(false),
                NavigationGroup::make('Payroll & Compensation')
                    ->collapsible(false),
                NavigationGroup::make('Reports')
                    ->icon('heroicon-o-chart-bar-square')
                    ->collapsible(false)
                    ->extraSidebarAttributes([
                        'class' => 'reports-nav-group',
                    ]),
                NavigationGroup::make('Settings')->collapsible(false),
            ])
            ->globalSearch(position: GlobalSearchPosition::Topbar)
            ->plugins([
                FilamentShieldPlugin::make(),
            ]);
    }
}
