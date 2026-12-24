<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table CLIF 3.0 « vitals » : format long, une mesure par ligne.
 * Référence : https://clif-icu.com/data-dictionary/data-dictionary-3.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vitals')) {
            return;
        }

        Schema::create('vitals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospitalization_id')              // CLIF: hospitalization_id
                  ->constrained('hospitalizations')
                  ->cascadeOnDelete();
            $table->dateTime('recorded_dttm');                    // CLIF: recorded_dttm (heure de saisie)
            $table->dateTime('measured_dttm')->nullable();        // CLIF 3.0: measured_dttm (heure de mesure au lit)
            $table->string('vital_name', 100);                    // CLIF: vital_name (libellé local)
            $table->string('vital_category', 40);                 // CLIF: vital_category (mCIDE, 11 valeurs)
            $table->decimal('vital_value', 8, 2);                 // CLIF: vital_value (unité de référence CLIF)
            $table->string('meas_site_name', 40)->nullable();     // CLIF: meas_site_name (arterial, cuff…)
            $table->foreignId('created_by')
                  ->nullable()
                  ->constrained('users')
                  ->nullOnDelete();
            // Local : saisie erronée barrée (jamais supprimée), exclue des courbes et de l'export
            $table->dateTime('entered_in_error_at')->nullable();
            $table->foreignId('entered_in_error_by')
                  ->nullable()
                  ->constrained('users')
                  ->nullOnDelete();
            $table->timestamps();

            $table->index(['hospitalization_id', 'vital_category', 'measured_dttm']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vitals');
    }
};
