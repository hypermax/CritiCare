<?php

namespace App\Observers;

use App\Models\Adt;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Hospitalization;

class HospitalizationObserver
{
    public function created(Hospitalization $hospitalization): void
    {
        // CLIF adt : premier segment de localisation = entrée en réanimation
        Adt::create([
            'hospitalization_id' => $hospitalization->id,
            'in_dttm'            => $hospitalization->admission_dttm,
            'location_name'      => Setting::get('service_name', 'Réanimation'),
            'location_category'  => 'icu',
            'location_type'      => Setting::get('icu_location_type', 'medical_icu'),
            'bed_id'             => (string) $hospitalization->bed_number,
            'created_by'         => $hospitalization->created_by,
        ]);

        AuditLog::record(
            'admission.created',
            "Admission de {$hospitalization->patient->full_name} — lit {$hospitalization->bed_number} ({$hospitalization->admission_source})",
            $hospitalization,
            [
                'ipp' => $hospitalization->patient->record_number,
                'lit' => $hospitalization->bed_number,
                'provenance' => $hospitalization->admission_source,
            ]
        );
    }

    public function updated(Hospitalization $hospitalization): void
    {
        // CLIF adt : la sortie de réanimation clôt le segment de localisation en cours
        if ($hospitalization->wasChanged('discharge_dttm') && $hospitalization->discharge_dttm) {
            $hospitalization->adtMovements()
                ->whereNull('out_dttm')
                ->update(['out_dttm' => $hospitalization->discharge_dttm, 'updated_at' => now()]);
        }

        // On ne trace que les changements de statut (= clôture du séjour)
        if (! $hospitalization->wasChanged('status')) {
            return;
        }

        $isDeceased = $hospitalization->status === 'deceased';

        AuditLog::record(
            $isDeceased ? 'discharge.deceased' : 'discharge.transferred',
            ($isDeceased ? 'Décès' : "Transfert vers {$hospitalization->discharge_destination}")
                ." — {$hospitalization->patient->full_name} (lit {$hospitalization->bed_number})",
            $hospitalization,
            [
                'ipp' => $hospitalization->patient->record_number,
                'lit' => $hospitalization->bed_number,
                'destination' => $hospitalization->discharge_destination,
                'cause_deces' => $isDeceased ? $hospitalization->death_cause : null,
                'duree_jours' => (int) $hospitalization->admission_dttm
                    ->diffInDays($hospitalization->discharge_dttm ?? now()) + 1,
            ]
        );
    }
}
