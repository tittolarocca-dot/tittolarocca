<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LastLoginAtTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email): User
    {
        return User::create([
            'name'              => ucfirst($role),
            'email'             => $email,
            'password'          => 'secret-pass',   // 'hashed'-Cast hasht beim Setzen
            'role'              => $role,
            'status'            => 'active',
            'email_verified_at' => now(),
        ]);
    }

    /** 1. Member meldet sich erfolgreich an → last_login_at wird gesetzt. */
    public function test_member_login_sets_last_login_at(): void
    {
        $user = $this->makeUser('member', 'member@x.ch');
        $this->assertNull($user->last_login_at);

        $this->post('/login', ['email' => 'member@x.ch', 'password' => 'secret-pass']);

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    /** 2. Inserent meldet sich erfolgreich an → last_login_at wird gesetzt. */
    public function test_inserent_login_sets_last_login_at(): void
    {
        $this->makeUser('inserent', 'inserent@x.ch');

        $this->post('/login', ['email' => 'inserent@x.ch', 'password' => 'secret-pass']);

        $this->assertNotNull(User::where('email', 'inserent@x.ch')->first()->last_login_at);
    }

    /** 3. Erneuter Login → Zeitpunkt wird aktualisiert. */
    public function test_relogin_updates_timestamp(): void
    {
        $user = $this->makeUser('member', 'repeat@x.ch');

        Carbon::setTestNow('2026-12-01 08:00:00');
        event(new Login('web', $user, false));
        $first = $user->fresh()->last_login_at;
        $this->assertTrue($first->equalTo(Carbon::parse('2026-12-01 08:00:00')));

        Carbon::setTestNow('2026-12-05 19:30:00');
        event(new Login('web', $user, false));
        $second = $user->fresh()->last_login_at;
        $this->assertTrue($second->equalTo(Carbon::parse('2026-12-05 19:30:00')));
        $this->assertTrue($second->greaterThan($first));

        Carbon::setTestNow();
    }

    /** 4. Fehlgeschlagenes Login → Zeitpunkt bleibt unverändert (NULL). */
    public function test_failed_login_does_not_set_last_login_at(): void
    {
        $this->makeUser('member', 'fail@x.ch');

        $this->post('/login', ['email' => 'fail@x.ch', 'password' => 'wrong-password']);

        $this->assertNull(User::where('email', 'fail@x.ch')->first()->last_login_at);
        $this->assertGuest();
    }

    /** 5. Normaler Seitenaufruf eines eingeloggten Users → Zeitpunkt bleibt unverändert. */
    public function test_page_visit_does_not_change_last_login_at(): void
    {
        $user = $this->makeUser('member', 'visit@x.ch');

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->post('/login', ['email' => 'visit@x.ch', 'password' => 'secret-pass']);
        $loginTime = $user->fresh()->last_login_at;
        $this->assertNotNull($loginTime);

        // Später normale Seite aufrufen – darf last_login_at NICHT anfassen.
        Carbon::setTestNow('2026-12-02 12:00:00');
        $this->get('/');

        $after = $user->fresh()->last_login_at;
        $this->assertTrue($after->equalTo($loginTime), 'last_login_at darf sich bei Seitenaufruf nicht ändern.');

        Carbon::setTestNow();
    }

    /** 6. Bestehender User ohne neuen Login → last_login_at bleibt NULL. */
    public function test_existing_user_without_login_is_null(): void
    {
        $user = $this->makeUser('member', 'old@x.ch');

        $this->assertNull($user->fresh()->last_login_at);
    }

    /**
     * Login-Update darf KEINE Nebenwirkungen auslösen: kein Eloquent-Event
     * (UserObserver), daher auch kein updated_at-Churn. (Query-Builder-Update.)
     */
    public function test_login_update_does_not_touch_updated_at(): void
    {
        $user = $this->makeUser('inserent', 'side@x.ch');
        $originalUpdatedAt = $user->fresh()->updated_at;

        Carbon::setTestNow(now()->addHour());
        event(new Login('web', $user, false));

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->last_login_at);
        $this->assertTrue(
            $fresh->updated_at->equalTo($originalUpdatedAt),
            'updated_at darf durch das last_login_at-Update nicht verändert werden.'
        );

        Carbon::setTestNow();
    }
}
