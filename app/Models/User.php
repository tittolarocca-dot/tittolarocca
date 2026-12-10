<?php
namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Cashier\Billable;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    use HasFactory, Notifiable, Billable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'status', 'email_verified_at', 'locale', 'import_batch_id',
        'gender', 'age', 'height_cm', 'weight_kg', 'city_id', 'location', 'languages',
        'smoking', 'bio', 'preferences', 'deactivated_at',
        'avatar_path', 'avatar_status', 'avatar_rejection_reason', 'avatar_moderated_at',
        'last_active_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'blocked_at'        => 'datetime',
            'deactivated_at'    => 'datetime',
            'avatar_moderated_at' => 'datetime',
            'last_active_at'    => 'datetime',
            'last_login_at'     => 'datetime',
            'languages'         => 'array',
            'smoking'           => 'boolean',
            'age'               => 'integer',
            'height_cm'         => 'integer',
            'weight_kg'         => 'integer',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return in_array($this->role, ['admin', 'moderator']);
    }

    public function isAdmin(): bool    { return $this->role === 'admin'; }
    public function isInserent(): bool { return $this->role === 'inserent'; }

    public function profile()  { return $this->hasOne(Profile::class); }
    /** Admin-Bulk-Import, der diesen User erstellt hat (sonst null = normale Registrierung). */
    public function importBatch() { return $this->belongsTo(ImportBatch::class, 'import_batch_id'); }
    public function city()     { return $this->belongsTo(City::class); }
    public function writtenReviews() { return $this->hasMany(Review::class, 'reviewer_user_id'); }
    public function messages() { return $this->hasMany(Message::class, 'from_user_id'); }
    public function platformSubscriptions() { return $this->hasMany(PlatformSubscription::class, 'subscriber_user_id'); }
    public function favorites() { return $this->belongsToMany(Profile::class, 'favorites')->withTimestamps(); }
    public function likes()     { return $this->belongsToMany(Profile::class, 'likes')->withTimestamps(); }
    /** Profile, denen dieser Nutzer folgt (getrennt von „Favorit"). */
    public function follows()   { return $this->belongsToMany(Profile::class, 'profile_follows', 'follower_user_id', 'profile_id')->withTimestamps(); }
    public function creditBalance()      { return $this->hasOne(CreditBalance::class); }
    public function creditTransactions() { return $this->hasMany(CreditTransaction::class); }
    public function chatBlocks()         { return $this->hasMany(ChatBlock::class); }

    /** Hat dieser Nutzer den angegebenen Nutzer im Chat blockiert? */
    public function hasBlocked(int $userId): bool
    {
        return $this->chatBlocks()->where('blocked_user_id', $userId)->exists();
    }

    /** Aktueller Credit-Saldo (0, falls noch kein Wallet angelegt). */
    public function creditsBalance(): int { return (int) ($this->creditBalance?->balance ?? 0); }

    public function isSubscribedTo(Profile $profile): bool
    {
        return $this->platformSubscriptions()
            ->where('profile_id', $profile->id)
            ->whereIn('status', ['active', 'trialing'])
            ->where('current_period_end', '>', now())
            ->exists();
    }
}
