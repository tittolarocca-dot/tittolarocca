<?php

namespace Tests\Unit;

use App\Filament\Resources\Profiles\Schemas\ProfileForm;
use PHPUnit\Framework\TestCase;

/**
 * Sichert die Stadt-Abstimmung im Admin-Profilformular ab:
 * Freitext-Stadt (location) hat Vorrang und setzt city_id auf null;
 * ohne Freitext bleibt die gewählte Stadt erhalten und location wird null.
 *
 * @see \App\Filament\Resources\Profiles\Schemas\ProfileForm::reconcileCity()
 */
class ProfileCityReconcileTest extends TestCase
{
    public function test_free_text_city_wins_and_nulls_city_id(): void
    {
        $data = ProfileForm::reconcileCity([
            'city_id'  => 5,
            'location' => 'Brugg',
        ]);

        $this->assertNull($data['city_id'], 'city_id muss bei Freitext null sein');
        $this->assertSame('Brugg', $data['location']);
    }

    public function test_free_text_is_trimmed(): void
    {
        $data = ProfileForm::reconcileCity([
            'city_id'  => 5,
            'location' => '  Brugg  ',
        ]);

        $this->assertNull($data['city_id']);
        $this->assertSame('Brugg', $data['location']);
    }

    public function test_selected_city_is_kept_when_no_free_text(): void
    {
        $data = ProfileForm::reconcileCity([
            'city_id'  => 5,
            'location' => '',
        ]);

        $this->assertSame(5, $data['city_id']);
        $this->assertNull($data['location'], 'Leerer Freitext muss als null gespeichert werden');
    }

    public function test_whitespace_only_free_text_counts_as_empty(): void
    {
        $data = ProfileForm::reconcileCity([
            'city_id'  => 5,
            'location' => '   ',
        ]);

        $this->assertSame(5, $data['city_id']);
        $this->assertNull($data['location']);
    }

    public function test_missing_location_key_is_handled(): void
    {
        $data = ProfileForm::reconcileCity([
            'city_id' => 5,
        ]);

        $this->assertSame(5, $data['city_id']);
        $this->assertNull($data['location']);
    }

    public function test_free_text_without_city_is_stored(): void
    {
        $data = ProfileForm::reconcileCity([
            'city_id'  => null,
            'location' => 'Kleinstadt XY',
        ]);

        $this->assertNull($data['city_id']);
        $this->assertSame('Kleinstadt XY', $data['location']);
    }
}
