<?php
namespace App\Http\Controllers\Inserent;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Category;
use App\Models\Tag;
use App\Services\CreditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Stripe\StripeClient;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        $user    = $request->user();
        $profile = $user->profile()->with(['city', 'category', 'categories', 'tags'])->first();

        return inertia('Inserent/Profile', [
            'profile'    => $profile ? [
                'id'                     => $profile->id,
                'display_name'           => $profile->display_name,
                'description'            => $profile->description,
                'city_id'                => $profile->city_id,
                'location'               => $profile->location,
                'category_id'            => $profile->category_id,
                'category_ids'           => $profile->categories->pluck('id')->all()
                                              ?: array_values(array_filter([$profile->category_id])),
                'age'                    => $profile->age,
                'nationality'            => $profile->nationality,
                'height_cm'              => $profile->height_cm,
                'eye_color'              => $profile->eye_color,
                'smoking'                => $profile->smoking,
                'tattoo'                 => $profile->tattoo,
                'intimate_area'          => $profile->intimate_area,
                'body_type'              => $profile->body_type,
                'gender'                 => $profile->gender,
                'origin'                 => $profile->origin,
                'weight_kg'              => $profile->weight_kg,
                'cup_size'               => $profile->cup_size,
                'breast_type'            => $profile->breast_type,
                'has_video'              => $profile->has_video,
                'languages'              => $profile->languages,
                'whatsapp_number'        => $profile->whatsapp_number,
                'telegram_username'      => $profile->telegram_username,
                'address'                => $profile->address,
                'website'                => $profile->website,
                'subscription_price_chf' => $profile->subscription_price_chf,
                'launch_gallery_free'    => (bool) $profile->launch_gallery_free,
                'show_activity_status'   => (bool) $profile->show_activity_status,
                'has_private_media'      => $profile->privateMedia()->exists(),
                'tag_ids'                => $profile->tags->pluck('id'),
                'status'                 => $profile->status,
                'listing_expires_at'     => $profile->listing_expires_at?->format('d.m.Y'),
            ] : null,
            'launchMode' => (bool) config('features.launch_mode'),
            // cities and categories come from HandleInertiaRequests (include slug)
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'group', 'slug']),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        if ($user->profile()->exists()) {
            return redirect()->route('inserat.profile.edit')
                ->with('error', 'Du hast bereits ein Profil.');
        }

        $data = $this->validateProfile($request);

        $profile = $user->profile()->create([
            'slug'                   => $this->uniqueSlug($data['display_name']),
            'display_name'           => $data['display_name'],
            'description'            => $data['description'] ?? null,
            'city_id'                => trim((string) ($data['location'] ?? '')) !== '' ? null : $data['city_id'],
            'location'               => trim((string) ($data['location'] ?? '')) !== '' ? trim($data['location']) : null,
            'category_id'            => $data['category_ids'][0],
            'age'                    => $data['age'],
            'nationality'            => $data['nationality'] ?? null,
            'height_cm'              => $data['height_cm'] ?? null,
            'eye_color'              => $data['eye_color'] ?? null,
            'smoking'                => $data['smoking'] ?? null,
            'tattoo'                 => $data['tattoo'] ?? null,
            'intimate_area'          => $data['intimate_area'] ?? null,
            'body_type'              => $data['body_type'] ?? null,
            'gender'                 => $data['gender'] ?? null,
            'origin'                 => $data['origin'] ?? null,
            'weight_kg'              => $data['weight_kg'] ?? null,
            'cup_size'               => $data['cup_size'] ?? null,
            'breast_type'            => $data['breast_type'] ?? null,
            'has_video'              => $data['has_video'] ?? false,
            'languages'              => $this->sanitizeLanguages($request),
            'subscription_price_chf' => $data['subscription_price_chf'],
            'launch_gallery_free'    => $request->boolean('launch_gallery_free'),
            'show_activity_status'   => $request->boolean('show_activity_status'),
            'telegram_username'      => $data['telegram_username'] ?? null,
            'address'                => $data['address'] ?? null,
            'website'                => $data['website'] ?? null,
            'status'                 => 'draft',
        ]);

        if (isset($data['whatsapp_number'])) {
            $profile->whatsapp_number = $data['whatsapp_number'];
            $profile->save();
        }

        if (! empty($data['tag_ids'])) {
            $profile->tags()->sync($data['tag_ids']);
        }

        // Mehrere Kategorien (max 3); category_id bleibt die erste als Haupt-Kategorie.
        $profile->categories()->sync($data['category_ids']);

        // Rolle auf inserent setzen falls noch nicht
        if ($user->role !== 'inserent') {
            $user->update(['role' => 'inserent']);
        }

        return redirect()->route('inserat.package.select')
            ->with('success', 'Profil gespeichert! Wähle jetzt ein Paket, um sichtbar zu werden.');
    }

    public function update(Request $request)
    {
        $profile = $request->user()->profile;

        if (! $profile) {
            return redirect()->route('inserat.profile.edit');
        }

        $data = $this->validateProfile($request);

        $profile->update([
            'display_name'           => $data['display_name'],
            'description'            => $data['description'] ?? null,
            'city_id'                => trim((string) ($data['location'] ?? '')) !== '' ? null : $data['city_id'],
            'location'               => trim((string) ($data['location'] ?? '')) !== '' ? trim($data['location']) : null,
            'category_id'            => $data['category_ids'][0],
            'age'                    => $data['age'],
            'nationality'            => $data['nationality'] ?? null,
            'height_cm'              => $data['height_cm'] ?? null,
            'eye_color'              => $data['eye_color'] ?? null,
            'smoking'                => $data['smoking'] ?? null,
            'tattoo'                 => $data['tattoo'] ?? null,
            'intimate_area'          => $data['intimate_area'] ?? null,
            'body_type'              => $data['body_type'] ?? null,
            'gender'                 => $data['gender'] ?? null,
            'origin'                 => $data['origin'] ?? null,
            'weight_kg'              => $data['weight_kg'] ?? null,
            'cup_size'               => $data['cup_size'] ?? null,
            'breast_type'            => $data['breast_type'] ?? null,
            'has_video'              => $data['has_video'] ?? false,
            'languages'              => $this->sanitizeLanguages($request),
            'subscription_price_chf' => $data['subscription_price_chf'],
            'launch_gallery_free'    => $request->boolean('launch_gallery_free'),
            'show_activity_status'   => $request->boolean('show_activity_status'),
            'telegram_username'      => $data['telegram_username'] ?? null,
            'address'                => $data['address'] ?? null,
            'website'                => $data['website'] ?? null,
        ]);

        if (isset($data['whatsapp_number'])) {
            $profile->whatsapp_number = $data['whatsapp_number'];
            $profile->save();
        }

        if (! empty($data['tag_ids'])) {
            $profile->tags()->sync($data['tag_ids']);
        }

        // Mehrere Kategorien (max 3); category_id bleibt die erste als Haupt-Kategorie.
        $profile->categories()->sync($data['category_ids']);

        // Launch-Bonus: private Galerie freigegeben + private Medien vorhanden → einmalig +3 Credits
        if (config('features.launch_mode') && $profile->launch_gallery_free && $profile->privateMedia()->exists()) {
            app(CreditService::class)->grantGalleryBonus($request->user(), $profile);
        }

        return redirect()->route('inserat.dashboard')
            ->with('success', 'Profil erfolgreich aktualisiert.');
    }

    /** Geoblocking: bis zu 5 Länder, in denen das Inserat nicht angezeigt wird. */
    public function updateBlockedCountries(Request $request)
    {
        $profile = $request->user()->profile;
        if (! $profile) {
            return back()->with('error', 'Kein Profil gefunden.');
        }

        $codes = array_keys(config('countries', []));
        $data  = $request->validate([
            'blocked_countries'   => ['nullable', 'array', 'max:5'],
            'blocked_countries.*' => ['string', 'in:' . implode(',', $codes)],
        ], [
            'blocked_countries.max' => 'Du kannst maximal 5 Länder auswählen.',
        ]);

        $profile->update(['blocked_countries' => array_values(array_unique($data['blocked_countries'] ?? []))]);

        return back()->with('success', 'Blockierte Länder gespeichert.');
    }

    public function deactivate(Request $request)
    {
        $profile = $request->user()->profile;

        if (!$profile) {
            return redirect()->route('inserat.dashboard');
        }

        $profile->update(['status' => 'draft']);

        return redirect()->route('inserat.dashboard')
            ->with('success', 'Profil deaktiviert. Es ist nicht mehr öffentlich sichtbar.');
    }

    public function destroy(Request $request)
    {
        $user    = $request->user();
        $profile = $user->profile;

        if (!$profile) {
            return redirect()->route('inserat.dashboard');
        }

        // Cancel active Stripe subscriptions for all subscribers
        $activeSubs = $profile->subscriptions()
            ->whereNotNull('stripe_subscription_id')
            ->whereIn('status', ['active'])
            ->get();

        if ($activeSubs->isNotEmpty()) {
            $stripe = new StripeClient(config('cashier.secret'));
            foreach ($activeSubs as $sub) {
                try {
                    $stripe->subscriptions->cancel($sub->stripe_subscription_id);
                } catch (\Exception $e) {
                    Log::warning("Could not cancel Stripe sub {$sub->stripe_subscription_id}: " . $e->getMessage());
                }
            }
        }

        // Delete all media files from storage
        Storage::disk('local')->deleteDirectory("media/{$profile->id}");

        // Delete profile — DB cascades handle media, subscriptions, reviews, payouts
        $profile->delete();

        // Reset user role back to member
        $user->update(['role' => 'member']);

        return redirect()->route('home')
            ->with('success', 'Dein Profil wurde erfolgreich gelöscht.');
    }

    /** Sprachen-Map { code: level(1–5) } serverseitig säubern. */
    private function sanitizeLanguages(Request $request): ?array
    {
        $allowed = ['de', 'en', 'fr', 'es', 'it', 'hu', 'ro', 'pt', 'ru', 'other'];
        $input   = $request->input('languages', []);
        if (! is_array($input)) {
            return null;
        }
        $out = [];
        foreach ($allowed as $code) {
            if (isset($input[$code]) && is_numeric($input[$code])) {
                $lvl = (int) $input[$code];
                if ($lvl >= 1 && $lvl <= 5) {
                    $out[$code] = $lvl;
                }
            }
        }
        return $out ?: null;
    }

    private function validateProfile(Request $request): array
    {
        return $request->validate([
            'display_name'           => ['required', 'string', 'min:2', 'max:60'],
            'description'            => ['nullable', 'string', 'max:2000'],
            'city_id'                => ['nullable', 'required_without:location', 'exists:cities,id'],
            'location'               => ['nullable', 'required_without:city_id', 'string', 'max:120'],
            'category_ids'           => ['required', 'array', 'min:1', 'max:3'],
            'category_ids.*'         => ['exists:categories,id'],
            'age'                    => ['required', 'integer', 'min:18', 'max:99'],
            'nationality'            => ['nullable', 'string', 'max:60'],
            'height_cm'              => ['nullable', 'integer', 'min:120', 'max:230'],
            'eye_color'              => ['nullable', 'string', 'max:30'],
            'smoking'                => ['nullable', 'boolean'],
            'tattoo'                 => ['nullable', 'boolean'],
            'intimate_area'          => ['nullable', 'string', 'max:30'],
            'body_type'              => ['nullable', 'string', 'max:30'],
            'gender'                 => ['nullable', 'string', 'max:20'],
            'origin'                 => ['nullable', 'string', 'max:40'],
            'weight_kg'              => ['nullable', 'integer', 'min:30', 'max:200'],
            'cup_size'               => ['nullable', 'string', 'max:10'],
            'breast_type'            => ['nullable', 'string', 'max:20'],
            'has_video'              => ['nullable', 'boolean'],
            'languages'              => ['nullable', 'array'],
            'whatsapp_number'        => ['nullable', 'string', 'max:20'],
            'telegram_username'      => ['nullable', 'string', 'max:100'],
            'address'                => ['nullable', 'string', 'max:255'],
            'website'                => ['nullable', 'url', 'max:255'],
            'subscription_price_chf' => ['required', 'numeric', 'min:9', 'max:999'],
            'launch_gallery_free'    => ['nullable', 'boolean'],
            'show_activity_status'   => ['nullable', 'boolean'],
            'tag_ids'                => ['nullable', 'array'],
            'tag_ids.*'              => ['exists:tags,id'],
        ], [
            'display_name.required'           => 'Bitte gib einen Namen an.',
            'display_name.min'                => 'Der Name muss mindestens 2 Zeichen lang sein.',
            'city_id.required_without'        => 'Bitte wähle eine Stadt oder trage den Ort selbst ein.',
            'location.required_without'       => 'Bitte wähle eine Stadt oder trage den Ort selbst ein.',
            'category_ids.required'           => 'Bitte wähle mindestens eine Kategorie.',
            'category_ids.min'                => 'Bitte wähle mindestens eine Kategorie.',
            'category_ids.max'                => 'Du kannst maximal 3 Kategorien wählen.',
            'age.required'                    => 'Bitte gib dein Alter an.',
            'age.min'                         => 'Du musst mindestens 18 Jahre alt sein.',
            'subscription_price_chf.required' => 'Bitte lege einen Abo-Preis fest.',
            'subscription_price_chf.min'      => 'Der Mindestpreis beträgt CHF 9.',
        ]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i    = 1;
        while (\App\Models\Profile::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }
        return $slug;
    }
}
