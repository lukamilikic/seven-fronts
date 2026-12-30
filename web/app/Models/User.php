<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable(['name', 'email', 'password', 'timezone', 'muted_alerts', 'email_alerts', 'quiet_from', 'quiet_to'])]
#[Hidden(['password', 'remember_token', 'address_hash'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    protected $attributes = ['muted_alerts' => '[]', 'email_alerts' => true, 'timezone' => 'UTC', 'tutorial_passed' => false];

    /** Whoever runs this server, by OWNER_ID. */
    public function isOwner(): bool
    {
        return $this->id === config('game.owner_id');
    }

    public function wants(string $alert): bool
    {
        return ! in_array($alert, $this->muted_alerts, true);
    }

    /** When the current quiet hours end, or null outside them. They may run past midnight. */
    public function quietUntil(): ?Carbon
    {
        if (! $this->quiet_from) {
            return null;
        }
        $now = now($this->timezone);
        $from = $now->copy()->setTimeFromTimeString($this->quiet_from);
        $to = $now->copy()->setTimeFromTimeString($this->quiet_to);
        if ($from < $to) {
            return $now >= $from && $now < $to ? $to : null;
        }

        return $now < $to ? $to : ($now >= $from ? $to->addDay() : null);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'muted_alerts' => 'array',
            'email_alerts' => 'boolean',
            'tutorial_passed' => 'boolean',
        ];
    }
}
