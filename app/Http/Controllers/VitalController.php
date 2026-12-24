<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Hospitalization;
use App\Models\Vital;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Surveillance : signes vitaux d'un séjour (CLIF 3.0 « vitals »).
 * Un relevé saisi à l'écran = une ligne par paramètre renseigné (format long CLIF).
 */
class VitalController extends Controller
{
    /** Périodes d'affichage proposées (heures ; 0 = tout le séjour). */
    private const PERIODS = [24 => '24 h', 72 => '72 h', 168 => '7 jours', 0 => 'Tout le séjour'];

    public function index(Request $request, Hospitalization $hospitalization)
    {
        $hours = (int) $request->query('h', 24);
        if (! array_key_exists($hours, self::PERIODS)) {
            $hours = 24;
        }

        $end   = $hospitalization->discharge_dttm ?? now();
        $start = $hours > 0 ? $end->copy()->subHours($hours) : $hospitalization->admission_dttm->copy();
        if ($start->lessThan($hospitalization->admission_dttm)) {
            $start = $hospitalization->admission_dttm->copy(); // jamais avant l'admission
        }

        $vitals = $hospitalization->vitals()
            ->with(['creator', 'errorMarker'])
            ->whereRaw('COALESCE(measured_dttm, recorded_dttm) >= ?', [$start])
            ->orderByRaw('COALESCE(measured_dttm, recorded_dttm) DESC')
            ->orderBy('id')
            ->get();

        // Tableau : une ligne par relevé (même heure de mesure + même auteur)
        $readings = $vitals
            ->groupBy(fn (Vital $v) => $v->taken_at->format('Y-m-d H:i').'|'.$v->created_by)
            ->map(fn ($group) => [
                'taken_at' => $group->first()->taken_at,
                'author'   => $group->first()->creator?->name,
                'site'     => $group->firstWhere(fn ($v) => in_array($v->vital_category, Vital::BP_CATEGORIES))?->meas_site_name,
                'values'   => $group->keyBy('vital_category'),
            ])
            ->values();

        // Courbes : mesures valides uniquement, par ordre chronologique
        $series = [];
        foreach ($vitals->whereNull('entered_in_error_at')->sortBy(fn ($v) => $v->taken_at->timestamp) as $v) {
            $series[$v->vital_category][] = ['x' => $v->taken_at->getTimestampMs(), 'y' => $v->vital_value];
        }

        return view('vitals.index', [
            'hospitalization' => $hospitalization->load('patient'),
            'readings'        => $readings,
            'series'          => $series,
            'categories'      => Vital::CATEGORIES,
            'periods'         => self::PERIODS,
            'hours'           => $hours,
            'rangeStart'      => $start->getTimestampMs(),
            'rangeEnd'        => $end->getTimestampMs(),
            'canRecord'       => $hospitalization->status === 'active',
        ]);
    }

    public function create(Hospitalization $hospitalization)
    {
        if ($hospitalization->status !== 'active') {
            return redirect()->route('vitals.index', $hospitalization)
                ->with('error', 'Ce séjour est clôturé : saisie impossible.');
        }

        return view('vitals.create', [
            'hospitalization' => $hospitalization->load('patient'),
            'categories'      => Vital::CATEGORIES,
            'bpSites'         => Vital::BP_SITES,
        ]);
    }

    public function store(Request $request, Hospitalization $hospitalization)
    {
        if ($hospitalization->status !== 'active') {
            return redirect()->route('vitals.index', $hospitalization)
                ->with('error', 'Ce séjour est clôturé : saisie impossible.');
        }

        $rules = [
            'measured_dttm'  => 'nullable|date|before_or_equal:now|after_or_equal:'.$hospitalization->admission_dttm->format('Y-m-d H:i:s'),
            'meas_site_name' => ['nullable', Rule::in(array_keys(Vital::BP_SITES))],
        ];
        $messages = ['measured_dttm.after_or_equal' => 'La mesure ne peut pas précéder l’admission.'];

        foreach (Vital::CATEGORIES as $key => $def) {
            $rules["values.$key"] = "nullable|numeric|min:{$def['min']}|max:{$def['max']}";
            $messages["values.$key.min"] = "{$def['label']} : valeur minimale {$def['min']} {$def['unit']}.";
            $messages["values.$key.max"] = "{$def['label']} : valeur maximale {$def['max']} {$def['unit']}.";
            $messages["values.$key.numeric"] = "{$def['label']} : nombre attendu.";
        }

        // Accepte la virgule décimale (37,5)
        $request->merge([
            'values' => collect($request->input('values', []))
                ->map(fn ($v) => is_string($v) ? str_replace(',', '.', trim($v)) : $v)
                ->all(),
        ]);

        $validated = $request->validate($rules, $messages);

        $values = collect($validated['values'] ?? [])->filter(fn ($v) => $v !== null && $v !== '');

        if ($values->isEmpty()) {
            return back()->withErrors(['values' => 'Renseignez au moins un paramètre.'])->withInput();
        }

        if ($values->has(['sbp', 'dbp']) && (float) $values['sbp'] <= (float) $values['dbp']) {
            return back()->withErrors(['values.sbp' => 'La PA systolique doit être supérieure à la diastolique.'])->withInput();
        }

        $now        = now();
        $measuredAt = isset($validated['measured_dttm']) ? Carbon::parse($validated['measured_dttm']) : $now;

        DB::transaction(function () use ($values, $hospitalization, $now, $measuredAt, $validated) {
            foreach ($values as $category => $value) {
                Vital::create([
                    'hospitalization_id' => $hospitalization->id,
                    'recorded_dttm'      => $now,
                    'measured_dttm'      => $measuredAt,
                    'vital_name'         => Vital::CATEGORIES[$category]['label'],
                    'vital_category'     => $category,
                    'vital_value'        => (float) $value,
                    'meas_site_name'     => in_array($category, Vital::BP_CATEGORIES, true)
                        ? ($validated['meas_site_name'] ?? 'unspecified')
                        : 'unspecified',
                    'created_by'         => auth()->id(),
                ]);
            }
        });

        AuditLog::record(
            'vitals.recorded',
            "Signes vitaux — {$hospitalization->patient->full_name} : {$values->count()} paramètre(s) à ".$measuredAt->format('d/m H:i'),
            $hospitalization,
            ['ipp' => $hospitalization->patient->record_number, 'parametres' => $values->keys()->all()]
        );

        return redirect()->route('vitals.index', $hospitalization)
            ->with('success', 'Relevé enregistré ('.$values->count().' paramètre(s)).');
    }

    /** Barre une mesure erronée (auteur de la saisie, senior ou admin). Jamais de suppression. */
    public function markError(Hospitalization $hospitalization, Vital $vital)
    {
        abort_unless($vital->hospitalization_id === $hospitalization->id, 404);

        $user = auth()->user();
        if ($vital->created_by !== $user->id && ! $user->hasAnyRole(['ADMIN', 'SENIOR'])) {
            abort(403, 'Seul l’auteur de la saisie ou un médecin senior peut barrer une mesure.');
        }

        if ($vital->entered_in_error_at === null) {
            $vital->update(['entered_in_error_at' => now(), 'entered_in_error_by' => $user->id]);

            AuditLog::record(
                'vitals.entered_in_error',
                "Mesure barrée — {$hospitalization->patient->full_name} : {$vital->vital_name} {$vital->display_value} (".$vital->taken_at->format('d/m H:i').')',
                $vital,
                ['ipp' => $hospitalization->patient->record_number, 'categorie' => $vital->vital_category, 'valeur' => $vital->vital_value]
            );
        }

        return back()->with('success', 'Mesure barrée : elle reste visible mais n’est plus prise en compte.');
    }
}
