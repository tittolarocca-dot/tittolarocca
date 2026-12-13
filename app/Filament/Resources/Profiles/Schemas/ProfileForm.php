<?php

namespace App\Filament\Resources\Profiles\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('display_name')->required()->columnSpan(2),
                // Jedes Inserat gehört zu einem Nutzer-Konto. Ohne user_id
                // schlägt der INSERT fehl (NOT NULL). Admin wählt das Konto.
                Select::make('user_id')
                    ->label('Inhaber-Konto')
                    ->relationship('user', 'email')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->columnSpan(2),
                Select::make('status')
                    ->options([
                        'draft'   => 'Entwurf',
                        'pending' => 'Ausstehend',
                        'active'  => 'Aktiv',
                        'expired' => 'Abgelaufen',
                        'blocked' => 'Gesperrt',
                    ])
                    ->required(),
                Select::make('verification_status')
                    ->label('Verifikationsstatus')
                    ->options([
                        'unverified' => 'Nicht beantragt',
                        'pending'    => 'Ausstehend',
                        'approved'   => 'Verifiziert',
                        'rejected'   => 'Abgelehnt',
                    ])
                    // Spalte ist NOT NULL (Default 'unverified') – leere Auswahl
                    // darf nicht als null gespeichert werden.
                    ->default('unverified')
                    ->selectablePlaceholder(false)
                    ->dehydrateStateUsing(fn ($state) => $state ?: 'unverified'),
                DateTimePicker::make('listing_expires_at')->label('Läuft ab'),
                // Stadt: entweder aus der Liste wählen ODER unten frei eintragen.
                // Mindestens eines von beiden ist Pflicht (required_without-Logik).
                Select::make('city_id')
                    ->label('Stadt')
                    ->relationship('city', 'name')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required(fn (Get $get): bool => blank($get('location')))
                    ->helperText('Stadt aus der Liste wählen – oder rechts „Stadt frei eingeben" nutzen, falls sie fehlt.')
                    ->validationMessages([
                        'required' => 'Bitte eine Stadt aus der Liste wählen oder rechts einen Ort frei eintragen.',
                    ]),
                // Freitext-Stadt: überschreibt die Auswahl oben. Wird in
                // profiles.location gespeichert; city_id wird dann auf null gesetzt
                // (siehe CreateProfile/EditProfile::mutateFormData... und
                // ProfileForm::reconcileCity()).
                TextInput::make('location')
                    ->label('Stadt frei eingeben')
                    ->maxLength(120)
                    ->live(onBlur: true)
                    ->required(fn (Get $get): bool => blank($get('city_id')))
                    ->helperText('Nur ausfüllen, wenn die Stadt nicht in der Liste ist. Hat Vorrang vor der Auswahl links.')
                    ->validationMessages([
                        'required' => 'Bitte eine Stadt aus der Liste wählen oder hier einen Ort frei eintragen.',
                    ]),
                Select::make('category_id')
                    ->label('Haupt-Kategorie')
                    ->relationship('category', 'name')
                    ->required(),
                Select::make('categories')
                    ->label('Kategorien (Mehrfach, max. 3)')
                    ->relationship('categories', 'name')
                    ->multiple()
                    ->preload()
                    ->maxItems(3)
                    ->helperText('Das Profil erscheint unter jeder gewählten Kategorie.'),
                TextInput::make('age')->numeric(),
                // Spalte ist NOT NULL (Default 10.00) – leeres Feld darf nicht als
                // null gespeichert werden; leer => 0 (kein Abo-Angebot).
                TextInput::make('subscription_price_chf')
                    ->label('Abo-Preis (CHF)')
                    ->numeric()
                    ->default(0)
                    ->dehydrateStateUsing(fn ($state) => ($state === null || $state === '') ? 0 : $state),
                // Kontaktdaten – werden im öffentlichen Inserat angezeigt.
                // whatsapp_number ist der (verschlüsselte) Telefon-/WhatsApp-Wert
                // und läuft über den Model-Mutator (fillable ergänzt).
                TextInput::make('whatsapp_number')
                    ->label('Telefon / WhatsApp')
                    ->tel()
                    ->maxLength(20),
                TextInput::make('website')
                    ->label('Website')
                    ->url()
                    ->maxLength(255),
                TextInput::make('telegram_username')
                    ->label('Telegram-Benutzername')
                    ->maxLength(100),
                TextInput::make('address')
                    ->label('Adresse')
                    ->maxLength(255),
                Toggle::make('launch_gallery_free')
                    ->label('Private Galerie im Launch kostenlos freigeben')
                    ->helperText('Registrierte Mitglieder erhalten im Launch-Modus kostenlosen Zugang zur privaten Galerie.')
                    ->columnSpanFull(),
                Textarea::make('description')->label('Beschreibung')->columnSpanFull(),
                Textarea::make('verification_rejected_reason')
                    ->label('Ablehnungsgrund')
                    ->columnSpanFull()
                    ->rows(2),
            ]);
    }

    /**
     * Stimmt city_id und location aufeinander ab, bevor gespeichert wird:
     * Ist eine Freitext-Stadt (location) gesetzt, gewinnt sie und city_id wird
     * auf null gesetzt. Ist location leer, wird sie als null gespeichert, damit
     * die gewählte Stadt aus der Liste greift. Wird von CreateProfile und
     * EditProfile aufgerufen.
     */
    public static function reconcileCity(array $data): array
    {
        $loc = trim((string) ($data['location'] ?? ''));

        if ($loc !== '') {
            $data['location'] = $loc;
            $data['city_id']  = null;
        } else {
            $data['location'] = null;
        }

        return $data;
    }
}
