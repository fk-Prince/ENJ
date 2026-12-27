<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The email with the link from PasswordLinkService. */
class ChoosePassword extends Notification
{
    public function __construct(public string $url) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(User $person): MailMessage
    {
        return (new MailMessage)
            ->subject('Choose your password')
            ->greeting("Hello {$person->first_name},")
            ->line('You have an account at ENJ Universal Skills Development Institute.')
            ->line("Your User ID is {$person->login_id}. Choose a password to log in.")
            ->action('Choose password', $this->url)
            ->line('This link works once, for three days. If it expired, ask the office for a new one.')
            ->salutation('ENJ Universal Skills Development Institute');
    }
}
