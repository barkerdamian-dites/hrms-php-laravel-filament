<?php

namespace App\Filament\Auth;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Schema;

/** Where someone lands when their role has no permissions. */
class NoAccess extends SimplePage
{
    protected static ?string $title = 'No access yet';

    protected ?string $subheading = 'You are signed in, but your role does not open any part of the admin site. Ask an administrator if you need access.';

    public function mount(): void
    {
        if (Filament::getCurrentOrDefaultPanel()->getRedirectUrl() !== Filament::getUrl()) {
            $this->redirect(Filament::getUrl());
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Actions::make([
                Action::make('employeePortal')
                    ->label('Go to the employee portal')
                    ->url(fn (): string => Filament::getPanel('employee')->getLoginUrl()),
            ])->fullWidth(),
        ]);
    }
}
