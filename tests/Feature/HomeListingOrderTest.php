<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\City;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Sichert die Reihenfolge der Inserate auf der Startseite ab:
 * Ein Push ("24h Top-Platzierung") hebt ein Inserat nur innerhalb des
 * Zeitfensters (features.push_hours) nach oben. Danach zählt wieder
 * "neueste zuerst", damit alte, längst gepushte Inserate neue nicht
 * dauerhaft verdrängen.
 */
class HomeListingOrderTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function makeProfile(string $slug, string $createdAt, ?string $pushedAt = null): Profile
    {
        $city = City::firstOrCreate(['slug' => 'zuerich'], ['name' => 'Zürich', 'canton' => 'ZH']);
        $cat  = Category::firstOrCreate(['slug' => 'escort'], ['name' => 'Escort']);

        $u = User::create([
            'name' => $slug, 'email' => $slug.'@x.ch', 'password' => bcrypt('x'),
            'role' => 'inserent', 'email_verified_at' => now(),
        ]);

        $p = Profile::create([
            'user_id' => $u->id, 'display_name' => ucfirst($slug), 'status' => 'active',
            'city_id' => $city->id, 'category_id' => $cat->id, 'subscription_price_chf' => 0,
            'verification_status' => 'approved',
            'listing_expires_at' => now()->addDays(30),
        ]);

        // created_at ist nicht fillable und pushed_at soll exakt gesetzt werden –
        // daher direkt per Query-Builder, ohne Eloquent-Timestamp-Automatik.
        DB::table('profiles')->where('id', $p->id)->update([
            'created_at' => $createdAt,
            'pushed_at'  => $pushedAt,
        ]);

        return $p->refresh();
    }

    public function test_active_push_is_on_top_then_newest_first(): void
    {
        // Reihenfolge der Erstellung bewusst gemischt, damit nicht zufällig
        // die Insert-Reihenfolge das Ergebnis bestimmt.
        $oldPushExpired = $this->makeProfile('anna', createdAt: now()->subDays(20)->toDateTimeString(), pushedAt: now()->subDays(3)->toDateTimeString());
        $fresh          = $this->makeProfile('bella', createdAt: now()->subHours(2)->toDateTimeString());
        $activePush     = $this->makeProfile('clara', createdAt: now()->subDays(10)->toDateTimeString(), pushedAt: now()->subHour()->toDateTimeString());

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home/Index', false)
            // 1. aktiv gepusht (innerhalb 24h), 2. neuestes, 3. alter/abgelaufener Push
            ->where('profiles.data.0.id', $activePush->id)
            ->where('profiles.data.1.id', $fresh->id)
            ->where('profiles.data.2.id', $oldPushExpired->id)
        );
    }

    public function test_new_listing_outranks_old_long_ago_pushed_listing(): void
    {
        // Genau der gemeldete Fall: ein altes, früher gepushtes Inserat darf
        // ein neu erstelltes nicht mehr nach unten drängen.
        $oldPushed = $this->makeProfile('dora', createdAt: now()->subDays(30)->toDateTimeString(), pushedAt: now()->subDays(5)->toDateTimeString());
        $brandNew  = $this->makeProfile('eva', createdAt: now()->toDateTimeString());

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home/Index', false)
            ->where('profiles.data.0.id', $brandNew->id)
            ->where('profiles.data.1.id', $oldPushed->id)
        );
    }
}
