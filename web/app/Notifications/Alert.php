<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

class Alert extends Notification
{
    public function __construct(
        public string $title,
        public string $body,
        public string $url,
        public string $tag,
        public bool $mayEmail = true,
        private int $ttl = 86400,
    ) {}

    public function toWebPush(): WebPushMessage
    {
        return (new WebPushMessage)->title($this->title)->body($this->body)->icon('/icon-192.png')->badge('/badge.png')
            // A newer alert about the same thing replaces the old one, but still makes a sound.
            ->tag($this->tag)->renotify()
            ->data(['url' => $this->url])
            ->options(['TTL' => $this->ttl, 'urgency' => 'high']);
    }

    /** Plain text on purpose: players write part of this, and must not be able to make links look like ours. */
    public function toMail(): MailMessage
    {
        return (new MailMessage)->subject($this->title)
            ->text('mail.alert', ['body' => $this->body, 'url' => url($this->url), 'settings' => url('/settings')]);
    }
}
