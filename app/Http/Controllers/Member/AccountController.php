<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Services\UserAvatar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Stripe\StripeClient;

class AccountController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();

        return inertia('Member/EditProfile', [
            'member' => [
                'name'        => $user->name,
                'avatar_url'    => $user->avatar_path
                    ? route('mitglied.avatar', $user->id) . '?v=' . ($user->updated_at?->timestamp ?? 1)
                    : null,
                'avatar_status' => $user->avatar_status,
                'gender'      => $user->gender,
                'age'         => $user->age,
                'height_cm'   => $user->height_cm,
                'weight_kg'   => $user->weight_kg,
                'city_id'     => $user->city_id,
                'location'    => $user->location,
                'languages'   => $user->languages ?? [],
                'smoking'     => $user->smoking,
                'bio'         => $user->bio,
                'preferences' => $user->preferences,
            ],
            // slug muss enthalten sein, da die geteilten cities (Header-Navigation)
            // damit überschrieben werden – sonst bricht route('city', city.slug).
            'cities' => City::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'canton', 'slug']),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'gender'      => ['nullable', Rule::in(['frau', 'mann', 'paar', 'trans', 'divers'])],
            'age'         => ['nullable', 'integer', 'min:18', 'max:99'],
            'height_cm'   => ['nullable', 'integer', 'min:120', 'max:230'],
            'weight_kg'   => ['nullable', 'integer', 'min:30', 'max:200'],
            'city_id'     => ['nullable', 'exists:cities,id'],
            'location'    => ['nullable', 'string', 'max:120'],
            'languages'   => ['nullable', 'array', 'max:15'],
            'languages.*' => ['string', 'max:40'],
            'smoking'     => ['nullable', 'boolean'],
            'bio'         => ['nullable', 'string', 'max:2500'],
            'preferences' => ['nullable', 'string', 'max:2500'],
        ]);

        // Freitext-Standort hat Vorrang: ist er gesetzt, wird die Dropdown-Stadt
        // geleert (nur EINE Quelle aktiv), sonst gilt die Auswahl.
        $loc = trim((string) ($data['location'] ?? ''));

        $user->update([
            'gender'      => $data['gender'] ?? null,
            'age'         => $data['age'] ?? null,
            'height_cm'   => $data['height_cm'] ?? null,
            'weight_kg'   => $data['weight_kg'] ?? null,
            'city_id'     => $loc !== '' ? null : ($data['city_id'] ?? null),
            'location'    => $loc !== '' ? $loc : null,
            'languages'   => ! empty($data['languages']) ? array_values($data['languages']) : null,
            'smoking'     => $data['smoking'] ?? null,
            'bio'         => $data['bio'] ?? null,
            'preferences' => $data['preferences'] ?? null,
        ]);

        return back()->with('success', 'Profil gespeichert.');
    }

    /** Profilfoto hochladen (Genitalien-Fotos sind nicht erlaubt – Hinweis im UI). */
    public function uploadAvatar(Request $request, UserAvatar $avatars)
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ], [
            'photo.image'    => 'Bitte lade eine gültige Bilddatei hoch.',
            'photo.mimes'    => 'Erlaubt sind JPG, PNG oder WebP.',
            'photo.max'      => 'Das Bild darf höchstens 12 MB gross sein.',
        ]);

        $ok = $avatars->store($request->user(), $request->file('photo'));

        return $ok
            ? back()->with('success', 'Profilfoto aktualisiert.')
            : back()->with('error', 'Ungültige oder zu grosse Bilddatei.');
    }

    /** Profilfoto entfernen. */
    public function deleteAvatar(Request $request, UserAvatar $avatars)
    {
        $avatars->delete($request->user());
        return back()->with('success', 'Profilfoto entfernt.');
    }

    /** Konto deaktivieren – reversibel: das nächste Login reaktiviert es. */
    public function deactivate(Request $request)
    {
        $user = $request->user();
        $user->update(['deactivated_at' => now()]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')
            ->with('success', 'Konto deaktiviert. Melde dich einfach wieder an, um es zu reaktivieren.');
    }

    /** Konto endgültig löschen. */
    public function destroy(Request $request)
    {
        $user = $request->user();

        // Aktive Stripe-Abos kündigen
        $subs = $user->platformSubscriptions()
            ->whereNotNull('stripe_subscription_id')
            ->whereIn('status', ['active', 'trialing'])
            ->get();

        if ($subs->isNotEmpty()) {
            $stripe = new StripeClient(config('cashier.secret'));
            foreach ($subs as $sub) {
                try {
                    $stripe->subscriptions->cancel($sub->stripe_subscription_id);
                } catch (\Throwable $e) {
                    Log::warning("Konto-Löschung: Stripe-Abo {$sub->stripe_subscription_id} nicht gekündigt: " . $e->getMessage());
                }
            }
        }

        $user->favorites()->detach();
        app(UserAvatar::class)->delete($user);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $user->delete(); // Bewertungen etc. via FK-Cascade

        return redirect()->route('home')->with('success', 'Dein Konto wurde gelöscht.');
    }
}
