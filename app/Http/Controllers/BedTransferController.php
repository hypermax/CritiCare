<?php

namespace App\Http\Controllers;

use App\Models\Adt;
use App\Models\AuditLog;
use App\Models\Hospitalization;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Changement de lit en cours de séjour (mouvement interne CLIF « adt »).
 * Clôt le segment de localisation en cours et en ouvre un nouveau.
 */
class BedTransferController extends Controller
{
    public function edit(Hospitalization $hospitalization)
    {
        if ($hospitalization->status !== 'active') {
            return redirect()->route('patients.show', $hospitalization->patient_id)
                ->with('error', 'Ce séjour est clôturé : changement de lit impossible.');
        }

        $occupiedBeds = Hospitalization::where('status', 'active')
            ->pluck('bed_number')
            ->map(fn ($bed) => (string) $bed)
            ->toArray();

        return view('bed-transfers.edit', [
            'hospitalization' => $hospitalization->load('patient', 'adtMovements'),
            'occupiedBeds'    => $occupiedBeds,
            'bedCount'        => Setting::nbBeds(),
        ]);
    }

    public function update(Request $request, Hospitalization $hospitalization)
    {
        if ($hospitalization->status !== 'active') {
            return redirect()->route('patients.show', $hospitalization->patient_id)
                ->with('error', 'Ce séjour est clôturé : changement de lit impossible.');
        }

        $validated = $request->validate([
            'bed_number' => 'required|integer|min:1|max:'.Setting::nbBeds(),
            'room_id'    => 'nullable|string|max:30',
            'moved_at'   => 'nullable|date|before_or_equal:now|after_or_equal:'.$hospitalization->admission_dttm->format('Y-m-d H:i:s'),
        ]);

        $oldBed = (string) $hospitalization->bed_number;
        $newBed = (string) $validated['bed_number'];

        if ($newBed === $oldBed) {
            return back()->withErrors(['bed_number' => 'Le patient est déjà dans ce lit.'])->withInput();
        }

        $bedTaken = Hospitalization::where('status', 'active')
            ->where('bed_number', $newBed)
            ->exists();

        if ($bedTaken) {
            return back()->withErrors(['bed_number' => 'Ce lit est déjà occupé par un patient hospitalisé.'])->withInput();
        }

        $movedAt = isset($validated['moved_at']) ? \Illuminate\Support\Carbon::parse($validated['moved_at']) : now();

        $current = $hospitalization->currentAdt;
        if ($current && $movedAt->lessThanOrEqualTo($current->in_dttm)) {
            return back()->withErrors(['moved_at' => 'L’heure du changement doit être postérieure à l’entrée dans le lit actuel ('.$current->in_dttm->format('d/m/Y H:i').').'])->withInput();
        }

        DB::transaction(function () use ($hospitalization, $current, $movedAt, $newBed, $validated) {
            $current?->update(['out_dttm' => $movedAt]);

            Adt::create([
                'hospitalization_id' => $hospitalization->id,
                'in_dttm'            => $movedAt,
                'location_name'      => $current->location_name ?? Setting::get('service_name', 'Réanimation'),
                'location_category'  => $current->location_category ?? 'icu',
                'location_type'      => $current->location_type ?? Setting::get('icu_location_type', 'medical_icu'),
                'room_id'            => $validated['room_id'] ?? null,
                'bed_id'             => $newBed,
                'created_by'         => auth()->id(),
            ]);

            // Le lit courant reste porté par le séjour (tableau de bord, admissions)
            $hospitalization->bed_number = $newBed;
            $hospitalization->save();
        });

        AuditLog::record(
            'adt.bed_changed',
            "Changement de lit — {$hospitalization->patient->full_name} : lit {$oldBed} → lit {$newBed}",
            $hospitalization,
            [
                'ipp' => $hospitalization->patient->record_number,
                'ancien_lit' => $oldBed,
                'nouveau_lit' => $newBed,
                'heure' => $movedAt->format('Y-m-d H:i'),
            ]
        );

        return redirect()->route('patients.show', $hospitalization->patient_id)
            ->with('success', "Changement de lit enregistré : lit {$oldBed} → lit {$newBed}.");
    }
}
