<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/** Sent straight away rather than queued, so the password is never stored in the jobs table. */
class TemporaryPassword extends Notification
{
    public function __construct(#[SensitiveParameter] public string $password) {}

    /** @return array<int, string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $app = config('app.name');

        return (new MailMessage)
            ->subject("Your {$app} admin login")
            ->greeting("Hello {$notifiable->name},")
            ->line("You can now sign in to the {$app} admin site.")
            ->line("**Email:** {$notifiable->email}")
            ->line("**Temporary password:** {$this->password}")
            ->action('Sign in', route('filament.admin.auth.login'))
            ->line('You will be asked to choose your own password when you sign in.')
            ->line('This is separate from your employee portal password, which has not changed.');
    }
}
