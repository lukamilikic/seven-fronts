<?php

namespace App\Models;

use App\Enums\GameStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\HasPushSubscriptions;

/** @property list<string> $muted_alerts */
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

    /** @return HasMany<Seat, $this> */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /**
     * Games against other people. Practice does not count.
     *
     * @return HasMany<Seat, $this>
     */
    private function seatsWithOthers(): HasMany
    {
        return $this->seats()->whereHas('game.seats', fn ($q) => $q->whereNotNull('user_id')->where('user_id', '!=', $this->id));
    }

    /** Seats that someone took over, and those still standing open. */
    public function seatsGivenUp(): int
    {
        return $this->seats_left + $this->seatsWithOthers()->whereNotNull('flagged_at')->count();
    }

    /** 12.11: at most one seat in five given up, and at most one order phase in twenty missed. The first miss is forgiven. */
    public function isReliable(): bool
    {
        $games = $this->seats_left + $this->seatsWithOthers()->whereHas('game', fn ($q) => $q->where('status', '!=', GameStatus::Lobby))->count();

        $played = Phase::whereIn('game_id', $this->seatsWithOthers()->select('game_id'))->whereNotNull('results')->whereRaw("state->>'phase' = 'orders'")->count();

        return $this->seatsGivenUp() * 5 <= $games && $this->seatsWithOthers()->sum('missed_total') <= max(1, $played / 20);
    }

    /** Signs out everyone who is using the account, except the session to keep. */
    public function changePassword(string $password, ?string $keep = null): void
    {
        $this->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $this->id)->when($keep, fn ($q) => $q->where('id', '!=', $keep))->delete();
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
            'deleted_at' => 'datetime',
            'password' => 'hashed',
            'muted_alerts' => 'array',
            'email_alerts' => 'boolean',
            'tutorial_passed' => 'boolean',
        ];
    }

    /** Names that browsers still report and that servers may no longer know. */
    private const RENAMED_ZONES = [
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires', 'America/Catamarca' => 'America/Argentina/Catamarca', 'America/Coral_Harbour' => 'America/Atikokan',
        'America/Cordoba' => 'America/Argentina/Cordoba', 'America/Godthab' => 'America/Nuuk', 'America/Indianapolis' => 'America/Indiana/Indianapolis',
        'America/Jujuy' => 'America/Argentina/Jujuy', 'America/Louisville' => 'America/Kentucky/Louisville', 'America/Mendoza' => 'America/Argentina/Mendoza',
        'Asia/Calcutta' => 'Asia/Kolkata', 'Asia/Katmandu' => 'Asia/Kathmandu', 'Asia/Rangoon' => 'Asia/Yangon', 'Asia/Saigon' => 'Asia/Ho_Chi_Minh',
        'Atlantic/Faeroe' => 'Atlantic/Faroe', 'Europe/Kiev' => 'Europe/Kyiv', 'Pacific/Enderbury' => 'Pacific/Kanton', 'Pacific/Ponape' => 'Pacific/Pohnpei', 'Pacific/Truk' => 'Pacific/Chuuk',
    ];

    /** The zone under a name this server knows, or UTC. A wrong clock is no reason to turn anyone away. */
    public static function zone(?string $name): string
    {
        $known = timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC);

        return collect([self::RENAMED_ZONES[$name] ?? null, $name, 'UTC'])->first(fn (?string $zone) => in_array($zone, $known, true));
    }
}
