<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table CLIF 3.0 « code_status » : limitations thérapeutiques / statut de réanimation.
 * En CLIF 3.0 la table est rattachée au patient (patient_id) ; hospitalization_id
 * est un champ local (contexte du séjour), non exporté.
 * Historique en écriture seule : une nouvelle décision remplace la précédente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('code_status')) {
            return;
        }

        Schema::create('code_status', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')                     // CLIF: patient_id
                  ->constrained('patients')
                  ->restrictOnDelete();
            $table->foreignId('hospitalization_id')             // local (non CLIF)
                  ->nullable()
                  ->constrained('hospitalizations')
                  ->nullOnDelete();
            $table->dateTime('start_dttm');                     // CLIF: start_dttm
            $table->string('code_status_name', 150);            // CLIF: code_status_name (libellé local)
            $table->string('code_status_category', 20);         // CLIF: code_status_category (mCIDE)
            $table->text('comment')->nullable();                // local : contexte de la décision
            $table->foreignId('created_by')
                  ->nullable()
                  ->constrained('users')
                  ->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'start_dttm']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('code_status');
    }
};
