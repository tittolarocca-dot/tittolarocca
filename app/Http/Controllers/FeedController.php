<?php

namespace App\Http\Controllers;

use App\Models\ProfilePost;
use App\Models\User;
use App\Support\RelativeTime;
use App\Support\SeoData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Globaler Community-Feed: führt die veröffentlichten, öffentlichen Beiträge
 * aller aktiven Profile zusammen (neueste zuerst). Nutzt die bestehende
 * ProfilePost-/Media-/Follow-Infrastruktur – kein paralleles System.
 */
class FeedController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request)
    {
        $user = $request->user();

        $paginator = $this->feedQuery()->paginate(self::PER_PAGE)->withQueryString();

        $data = [
            'posts'       => $this->mapPosts($paginator->getCollection(), $user),
            'nextPageUrl' => $paginator->nextPageUrl(),
        ];

        // Infinite Scroll: Folgeseiten werden per fetch als JSON nachgeladen.
        if ($request->boolean('json')) {
            return response()->json($data);
        }

        app(SeoData::class)
            ->forPage(__('feed.seo_title'), __('feed.seo_desc'))
            ->setCanonical(route('feed'));

        return Inertia::render('Feed/Index', $data + [
            'isAuthed'       => (bool) $user,
            'newProfiles'    => $this->newProfiles(),
            'onlineProfiles' => $this->onlineProfiles(),
        ]);
    }

    /**
     * Nur VERÖFFENTLICHTE, ÖFFENTLICHE Beiträge von AKTIVEN Profilen.
     * Entwürfe (published_at null/zukünftig), followers-/private-Beiträge und
     * inaktive/abgelaufene Profile sind ausgeschlossen.
     */
    private function feedQuery()
    {
        return ProfilePost::query()
            ->where('visibility', 'public')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereHas('profile', fn ($q) => $q
                ->where('status', 'active')
                ->where('listing_expires_at', '>', now()))
            ->with([
                'profile:id,user_id,display_name,slug,city_id,verification_status,identity_verification_status',
                'profile.city:id,name',
                'profile.publicMedia' => fn ($q) => $q->where('type', 'image')->orderBy('sort_order'),
                'media',
            ])
            ->orderByDesc('published_at');
    }

    /** Ein paar neueste aktive Profile für die Feed-Sidebar. */
    private function newProfiles(): array
    {
        return \App\Models\Profile::where('status', 'active')
            ->where('listing_expires_at', '>', now())
            ->with([
                'city:id,name',
                'publicMedia' => fn ($q) => $q->where('type', 'image')->orderBy('sort_order'),
            ])
            ->latest('created_at')
            ->take(6)
            ->get()
            ->map(fn ($p) => $this->miniProfile($p))
            ->values()->all();
    }

    /**
     * Profile, die JETZT online sind – nur echte Daten: Status freigegeben
     * (show_activity_status) UND in den letzten 10 Minuten aktiv.
     */
    private function onlineProfiles(): array
    {
        $threshold = now()->subMinutes(10);

        return \App\Models\Profile::where('profiles.status', 'active')
            ->where('profiles.listing_expires_at', '>', now())
            ->where('profiles.show_activity_status', true)
            ->join('users', 'users.id', '=', 'profiles.user_id')
            ->where('users.last_active_at', '>=', $threshold)
            ->orderByDesc('users.last_active_at')
            ->select('profiles.*')
            ->with([
                'city:id,name',
                'publicMedia' => fn ($q) => $q->where('type', 'image')->orderBy('sort_order'),
            ])
            ->take(8)
            ->get()
            ->map(fn ($p) => $this->miniProfile($p))
            ->values()->all();
    }

    /** Kompakte Profil-Darstellung für die Sidebar. */
    private function miniProfile($p): array
    {
        $img = $p->publicMedia->first();
        return [
            'slug'         => $p->slug,
            'display_name' => $p->display_name,
            'city'         => $p->city?->name ?? $p->location,
            'avatar'       => $img ? ($img->src['thumbnail'] ?? $img->url) : null,
            'verified'     => $p->identity_verification_status === 'approved' || $p->verification_status === 'approved',
        ];
    }

    private function mapPosts($posts, ?User $user): array
    {
        // Welche Profile folgt der/die Betrachter:in? (bestehende Follow-Relation)
        $followed = $user
            ? DB::table('profile_follows')->where('follower_user_id', $user->id)->pluck('profile_id')->flip()
            : collect();

        return $posts->map(function ($p) use ($followed) {
            $profile = $p->profile;
            $avatar  = $profile?->publicMedia->first();

            return [
                'id'    => $p->id,
                'text'  => $p->text,
                'time'  => RelativeTime::short($p->published_at ?? $p->created_at),
                'media' => $p->media->map(fn ($m) => [
                    'id'   => $m->id,
                    'type' => $m->type,
                    'src'  => $m->type === 'image' ? ($m->src['card'] ?? $m->url) : $m->url,
                    'full' => $m->type === 'image' ? ($m->src['full'] ?? $m->url) : $m->url,
                ])->values(),
                'author' => [
                    'name'         => $profile?->display_name,
                    'slug'         => $profile?->slug,
                    'city'         => $profile?->city?->name ?? $profile?->location,
                    'verified'     => $profile && ($profile->identity_verification_status === 'approved'
                                        || $profile->verification_status === 'approved'),
                    'avatar_url'   => $avatar ? ($avatar->src['thumbnail'] ?? $avatar->url) : null,
                    'is_following' => $profile ? $followed->has($profile->id) : false,
                ],
            ];
        })->values()->all();
    }
}
