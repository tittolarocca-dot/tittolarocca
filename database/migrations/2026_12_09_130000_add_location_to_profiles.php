<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Freitext-Standort für Inserenten-Profile (Stadt/Ortschaft selbst
     * eintragen, falls sie nicht in der cities-Auswahl steht). Ergänzt
     * city_id; wenn gesetzt, hat der Freitext Vorrang und city_id ist null.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('profiles', 'location')) {
                $table->string('location', 120)->nullable()->after('city_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            if (Schema::hasColumn('profiles', 'location')) {
                $table->dropColumn('location');
            }
        });
    }
};
