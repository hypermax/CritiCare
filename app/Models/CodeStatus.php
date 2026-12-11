<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Statut de réanimation / limitation thérapeutique (table CLIF 3.0 « code_status »).
 */
class CodeStatus extends Model
{
    protected $table = 'code_status';

    /** Catégories CLIF 3.0 (mCIDE), toutes acceptées à l'export. */
    public const CLIF_CATEGORIES = [
        'dnr', 'dnar', 'udnr', 'dnr_or_dni', 'dnar_or_dni',
        'dni_only', 'and', 'full', 'presume_full', 'other',
    ];

    /**
     * Choix proposés à la saisie dans le service : catégorie CLIF => libellé local.
     * Le libellé est enregistré dans code_status_name.
     */
    public const CHOICES = [
        'full'       => 'Réanimation complète',
        'dni_only'   => 'Pas d’intubation (DNI)',
        'dnr'        => 'Pas de réanimation cardio-pulmonaire en cas d’arrêt (DNR)',
        'dnr_or_dni' => 'Ni réanimation cardio-pulmonaire ni intubation (DNR + DNI)',
        'and'        => 'Soins de confort exclusifs (arrêt des thérapeutiques actives)',
        'other'      => 'Autre limitation (à préciser)',
    ];

    /** Couleurs Tailwind par catégorie (classes complètes pour Vite). */
    public const COLORS = [
        'full'         => 'bg-green-100 text-green-800 border-green-300',
        'presume_full' => 'bg-gray-100 text-gray-700 border-gray-300',
        'dni_only'     => 'bg-amber-100 text-amber-800 border-amber-300',
        'dnr'          => 'bg-orange-100 text-orange-800 border-orange-300',
        'dnr_or_dni'   => 'bg-red-100 text-red-800 border-red-300',
        'and'          => 'bg-purple-100 text-purple-800 border-purple-300',
        'other'        => 'bg-amber-100 text-amber-800 border-amber-300',
    ];

    /** Libellés courts pour les badges. */
    public const SHORT_LABELS = [
        'full'         => 'Réa complète',
        'presume_full' => 'Statut non renseigné',
        'dni_only'     => 'DNI',
        'dnr'          => 'DNR',
        'dnr_or_dni'   => 'DNR + DNI',
        'and'          => 'Confort',
        'other'        => 'Limitation',
    ];

    protected $fillable = [
        'patient_id',
        'hospitalization_id',
        'start_dttm',
        'code_status_name',
        'code_status_category',
        'comment',
        'created_by',
    ];

    protected $casts = [
        'start_dttm' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function hospitalization(): BelongsTo
    {
        return $this->belongsTo(Hospitalization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getColorAttribute(): string
    {
        return self::COLORS[$this->code_status_category] ?? 'bg-gray-100 text-gray-700 border-gray-300';
    }

    public function getShortLabelAttribute(): string
    {
        return self::SHORT_LABELS[$this->code_status_category] ?? $this->code_status_category;
    }

    /** Vrai si le statut comporte une limitation (tout sauf réanimation complète). */
    public function getIsLimitationAttribute(): bool
    {
        return ! in_array($this->code_status_category, ['full', 'presume_full'], true);
    }
}
