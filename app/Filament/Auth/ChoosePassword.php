<?php

namespace App\Filament\Auth;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Shown after signing in with a temporary password.
 *
 * @property-read Schema $form
 */
class ChoosePassword extends SimplePage
{
    protected static ?string $title = 'Choose your password';

    protected ?string $subheading = 'You signed in with a temporary password. Choose your own to continue.';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        if (! Filament::auth()->user()->must_change_password) {
            $this->redirect(Filament::getUrl());

            return;
        }

        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('password')
                ->label('New password')
                ->password()
                ->revealable()
                ->autocomplete('new-password')
                ->autofocus()
                ->required()
                ->maxLength(64)
                ->rule(Password::default())
                ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (Hash::check((string) $value, Filament::auth()->user()->getAuthPassword())) {
                        $fail('Choose a password different from the temporary one.');
                    }
                }])
                ->same('passwordConfirmation')
                ->validationMessages(['same' => 'The two passwords do not match.'])
                ->helperText('At least 8 characters.'),
            TextInput::make('passwordConfirmation')
                ->label('Confirm new password')
                ->password()
                ->revealable()
                ->autocomplete('new-password')
                ->required()
                ->dehydrated(false),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('Save and continue')->submit('save')])->fullWidth()->key('form-actions'),
                ]),
        ]);
    }

    public function save(): void
    {
        $user = Filament::auth()->user();

        if (! $user->must_change_password) {
            $this->redirect(Filament::getUrl());

            return;
        }

        $user->forceFill([
            'password' => $this->form->getState()['password'],
            'must_change_password' => false,
            'remember_token' => Str::random(60),
        ])->save();

        // Keeps them signed in: a changed password otherwise ends the session.
        session()->put('password_hash_'.Filament::getAuthGuard(), $user->getAuthPassword());

        Notification::make()->title('Password saved')->success()->send();

        $this->redirect(Filament::getUrl());
    }
}
