<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** For the old address of an account, in case it was not its owner who changed it. */
class AddressChanged extends Notification
{
    public function __construct(private string $name) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)->subject('Your Seven Fronts account has a new email address')
            ->text('mail.notice', ['body' => "The account $this->name no longer uses this address. If that was not you, someone else knows your password: write to whoever runs this site."]);
    }
}
