<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Signe vital (table CLIF 3.0 « vitals ») : une mesure par ligne.
 */
class Vital extends Model
{
    /**
     * Les 11 catégories CLIF 3.0 avec libellé français, unité et bornes de plausibilité
     * (valeurs hors bornes refusées à la saisie). Ordre = ordre d'affichage.
     */
    public const CATEGORIES = [
        'heart_rate'               => ['label' => 'Fréquence cardiaque',      'short' => 'FC',    'unit' => 'bpm',   'min' => 0,   'max' => 300, 'step' => '1'],
        'sbp'                      => ['label' => 'PA systolique',            'short' => 'PAS',   'unit' => 'mmHg',  'min' => 0,   'max' => 300, 'step' => '1'],
        'dbp'                      => ['label' => 'PA diastolique',           'short' => 'PAD',   'unit' => 'mmHg',  'min' => 0,   'max' => 250, 'step' => '1'],
        'map'                      => ['label' => 'PA moyenne',               'short' => 'PAM',   'unit' => 'mmHg',  'min' => 0,   'max' => 250, 'step' => '1'],
        'respiratory_rate'         => ['label' => 'Fréquence respiratoire',   'short' => 'FR',    'unit' => '/min',  'min' => 0,   'max' => 80,  'step' => '1'],
        'spo2'                     => ['label' => 'SpO2',                     'short' => 'SpO2',  'unit' => '%',     'min' => 0,   'max' => 100, 'step' => '1'],
        'temp_c'                   => ['label' => 'Température',              'short' => 'T°',    'unit' => '°C',    'min' => 25,  'max' => 45,  'step' => '0.1'],
        'weight_kg'                => ['label' => 'Poids',                    'short' => 'Poids', 'unit' => 'kg',    'min' => 0.5, 'max' => 400, 'step' => '0.1'],
        'height_cm'                => ['label' => 'Taille',                   'short' => 'Taille','unit' => 'cm',    'min' => 30,  'max' => 250, 'step' => '1'],
        'intracranial_pressure'    => ['label' => 'Pression intracrânienne',  'short' => 'PIC',   'unit' => 'mmHg',  'min' => -10, 'max' => 100, 'step' => '1'],
        'pulse_pressure_variation' => ['label' => 'Variation de pression pulsée', 'short' => 'VPP', 'unit' => '%',   'min' => 0,   'max' => 100, 'step' => '1'],
    ];

    /** Catégories concernées par le site de mesure de la pression artérielle. */
    public const BP_CATEGORIES = ['sbp', 'dbp', 'map'];

    /** Sites de mesure de la PA : valeur stockée (meas_site_name) => libellé. */
    public const BP_SITES = [
        'cuff'     => 'Brassard (non invasif)',
        'arterial' => 'Cathéter artériel (invasif)',
    ];

    protected $fillable = [
        'hospitalization_id',
        'recorded_dttm',
        'measured_dttm',
        'vital_name',
        'vital_category',
        'vital_value',
        'meas_site_name',
        'created_by',
        'entered_in_error_at',
        'entered_in_error_by',
    ];

    protected $casts = [
        'recorded_dttm'       => 'datetime',
        'measured_dttm'       => 'datetime',
        'entered_in_error_at' => 'datetime',
        'vital_value'         => 'float',
    ];

    public function hospitalization(): BelongsTo
    {
        return $this->belongsTo(Hospitalization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function errorMarker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_in_error_by');
    }

    /** Mesures valides (non barrées). */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('entered_in_error_at');
    }

    /** Heure de référence clinique : heure de mesure, sinon heure de saisie. */
    public function getTakenAtAttribute()
    {
        return $this->measured_dttm ?? $this->recorded_dttm;
    }

    /** Valeur formatée sans zéros inutiles (ex. 37.5, 120). */
    public function getDisplayValueAttribute(): string
    {
        return rtrim(rtrim(number_format($this->vital_value, 1, ',', ''), '0'), ',');
    }
}
