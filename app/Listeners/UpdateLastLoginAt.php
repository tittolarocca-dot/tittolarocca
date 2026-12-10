<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;

/**
 * Setzt users.last_login_at bei JEDER erfolgreichen Anmeldung (Laravel feuert
 * das Login-Event nur bei erfolgreichem Login, nicht bei Fehlversuchen).
 *
 * Bewusst per reinem DB-Query-Builder (DB::table) statt Eloquent:
 *   - löst KEINE Model-Events / den UserObserver aus (kein Launch-Bonus,
 *     keine Benachrichtigungen, keine Profil-Nebenwirkungen)
 *   - fasst updated_at NICHT an (Eloquent::update() würde updated_at setzen)
 *   - schreibt ausschliesslich die Spalte last_login_at
 */
class UpdateLastLoginAt
{
    public function handle(Login $event): void
    {
        $user = $event->user;

        // Nur unsere eigenen User (andere Guards/Authenticatables ignorieren).
        if (! $user instanceof User) {
            return;
        }

        DB::table('users')
            ->where('id', $user->getAuthIdentifier())
            ->update(['last_login_at' => now()]);
    }
}
