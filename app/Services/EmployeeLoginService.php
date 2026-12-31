<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\User;
use App\Notifications\TemporaryPassword;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Creates admin logins for employees who need one and emails them a temporary password. */
class EmployeeLoginService
{
    /** Nothing happens if their login was removed by hand or the email address already has one. */
    public function createFor(Employer $employer): void
    {
        $email = Str::lower(trim((string) $employer->email));

        if ($email === '' || $employer->user_id || $employer->login_removed || User::query()->withEmail($email)->exists()) {
            return;
        }

        $user = DB::transaction(function () use ($employer, $email): User {
            $user = new User(['name' => $employer->getFilamentName(), 'email' => $email, 'password' => Str::password(32)]);
            $user->forceFill(['must_change_password' => true])->save();

            // Saving the login links it to the employee with its email address and gives it their position's roles.
            $employer->setAttribute('user_id', $user->id)->syncOriginalAttribute('user_id');

            return $user;
        });

        DB::afterCommit(function () use ($user): void {
            $sent = $this->emailTemporaryPassword($user);

            if (! auth('web')->check()) {
                return;
            }

            $sent
                ? Notification::make()->title("Admin login created for {$user->name}")->body("A temporary password was emailed to {$user->email}.")->success()->send()
                : Notification::make()->title("Admin login created for {$user->name}, but the email could not be sent")->body('An administrator can send it again from Settings → Users.')->warning()->persistent()->send();
        });
    }

    /** Replaces the password only once the email has gone out. */
    public function emailTemporaryPassword(User $user): bool
    {
        $password = Str::password(12, symbols: false);

        try {
            $user->notifyNow(new TemporaryPassword($password));
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        return true;
    }
}
