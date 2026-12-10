<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * profiles.city_id muss nullable werden: wenn ein Inserent den Ort frei
     * einträgt (profiles.location), ist city_id null. Der Foreign-Key wird
     * dafür kurz entfernt, die Spalte nullable gemacht und der FK neu gesetzt.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropForeign(['city_id']);
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('city_id')->nullable()->change();
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->foreign('city_id')->references('id')->on('cities')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Achtung: Zurückdrehen schlägt fehl, falls bereits Profile mit
        // city_id = null existieren (NOT NULL würde diese verletzen).
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropForeign(['city_id']);
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('city_id')->nullable(false)->change();
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->foreign('city_id')->references('id')->on('cities')->restrictOnDelete();
        });
    }
};
