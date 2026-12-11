<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table CLIF 3.0 « adt » (Admissions, Discharges, Transfers).
 * Une ligne = un segment de localisation physique du patient (start-stop).
 * Référence : https://clif-icu.com/data-dictionary/data-dictionary-3.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('adt')) {
            Schema::create('adt', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospitalization_id')          // CLIF: hospitalization_id
                      ->constrained('hospitalizations')
                      ->cascadeOnDelete();
                $table->dateTime('in_dttm');                      // CLIF: in_dttm
                $table->dateTime('out_dttm')->nullable();         // CLIF: out_dttm (null = segment en cours)
                $table->string('location_name', 100);             // CLIF: location_name (libellé local)
                $table->string('location_category', 30)->default('icu'); // CLIF: location_category (mCIDE)
                $table->string('location_type', 50)->nullable();  // CLIF: location_type (type d'USI)
                $table->string('room_id', 30)->nullable();        // CLIF 3.0: room_id
                $table->string('bed_id', 30)->nullable();         // CLIF 3.0: bed_id
                $table->foreignId('created_by')
                      ->nullable()
                      ->constrained('users')
                      ->nullOnDelete();
                $table->timestamps();

                $table->index(['hospitalization_id', 'in_dttm']); // clé composite CLIF
            });
        }

        // Paramètre : type d'USI CLIF (location_type) du service
        DB::table('settings')->insertOrIgnore([
            'key' => 'icu_location_type',
            'value' => 'medical_icu',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Reprise de l'existant : un segment adt par séjour déjà enregistré
        $serviceName = DB::table('settings')->where('key', 'service_name')->value('value') ?? 'Réanimation';

        DB::table('hospitalizations')
            ->whereNotIn('id', DB::table('adt')->select('hospitalization_id'))
            ->orderBy('id')
            ->each(function ($stay) use ($serviceName) {
                DB::table('adt')->insert([
                    'hospitalization_id' => $stay->id,
                    'in_dttm' => $stay->admission_dttm,
                    'out_dttm' => $stay->discharge_dttm,
                    'location_name' => $serviceName,
                    'location_category' => 'icu',
                    'location_type' => 'medical_icu',
                    'bed_id' => $stay->bed_number,
                    'created_by' => $stay->created_by,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('adt');
        DB::table('settings')->where('key', 'icu_location_type')->delete();
    }
};
