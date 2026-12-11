<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CodeStatus;
use App\Models\Hospitalization;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Statut de réanimation / limitations thérapeutiques (CLIF 3.0 « code_status »).
 * Saisie réservée au médecin senior (et à l'administrateur) ; consultation par tous.
 * Historique en écriture seule : on ne modifie jamais une décision, on en saisit une nouvelle.
 */
class CodeStatusController extends Controller
{
    public function create(Hospitalization $hospitalization)
    {
        if ($hospitalization->status !== 'active') {
            return redirect()->route('patients.show', $hospitalization->patient_id)
                ->with('error', 'Ce séjour est clôturé : le statut de réanimation ne peut plus être modifié.');
        }

        $hospitalization->load('patient.codeStatuses.creator');

        return view('code-status.create', [
            'hospitalization' => $hospitalization,
            'current'         => $hospitalization->currentCodeStatus(),
            'choices'         => CodeStatus::CHOICES,
        ]);
    }

    public function store(Request $request, Hospitalization $hospitalization)
    {
        if ($hospitalization->status !== 'active') {
            return redirect()->route('patients.show', $hospitalization->patient_id)
                ->with('error', 'Ce séjour est clôturé : le statut de réanimation ne peut plus être modifié.');
        }

        $validated = $request->validate([
            'code_status_category' => ['required', Rule::in(array_keys(CodeStatus::CHOICES))],
            'other_label'          => 'required_if:code_status_category,other|nullable|string|max:150',
            'comment'              => 'nullable|string|max:1000',
            'start_dttm'           => 'nullable|date|before_or_equal:now|after_or_equal:'.$hospitalization->admission_dttm->format('Y-m-d H:i:s'),
        ], [
            'other_label.required_if' => 'Précisez la limitation décidée.',
            'start_dttm.after_or_equal' => 'La décision ne peut pas précéder l’admission.',
        ]);

        $category = $validated['code_status_category'];
        $current  = $hospitalization->currentCodeStatus();

        if ($current && $current->code_status_category === $category && $category !== 'other') {
            return back()->withErrors(['code_status_category' => 'Ce statut est déjà en vigueur.'])->withInput();
        }

        $codeStatus = CodeStatus::create([
            'patient_id'           => $hospitalization->patient_id,
            'hospitalization_id'   => $hospitalization->id,
            'start_dttm'           => isset($validated['start_dttm']) ? Carbon::parse($validated['start_dttm']) : now(),
            'code_status_name'     => $category === 'other' ? trim($validated['other_label']) : CodeStatus::CHOICES[$category],
            'code_status_category' => $category,
            'comment'              => $validated['comment'] ?? null,
            'created_by'           => auth()->id(),
        ]);

        AuditLog::record(
            'code_status.changed',
            "Statut de réanimation — {$hospitalization->patient->full_name} : {$codeStatus->code_status_name}",
            $codeStatus,
            [
                'ipp' => $hospitalization->patient->record_number,
                'ancien' => $current?->code_status_category,
                'nouveau' => $category,
            ]
        );

        return redirect()->route('patients.show', $hospitalization->patient_id)
            ->with('success', "Statut de réanimation enregistré : {$codeStatus->code_status_name}.");
    }
}
