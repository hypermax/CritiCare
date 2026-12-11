<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Segment de localisation physique d'un séjour (table CLIF 3.0 « adt »).
 * Le segment en cours a out_dttm = null.
 */
class Adt extends Model
{
    protected $table = 'adt';

    /** Catégories de localisation CLIF 3.0 (mCIDE). */
    public const LOCATION_CATEGORIES = [
        'ed', 'ward', 'stepdown', 'icu', 'procedural', 'l_and_d',
        'hospice', 'psych', 'rehab', 'radiology', 'dialysis', 'other',
    ];

    protected $fillable = [
        'hospitalization_id',
        'in_dttm',
        'out_dttm',
        'location_name',
        'location_category',
        'location_type',
        'room_id',
        'bed_id',
        'created_by',
    ];

    protected $casts = [
        'in_dttm' => 'datetime',
        'out_dttm' => 'datetime',
    ];

    public function hospitalization(): BelongsTo
    {
        return $this->belongsTo(Hospitalization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Durée du segment en heures (jusqu'à maintenant si en cours). */
    public function getDurationHoursAttribute(): int
    {
        return (int) $this->in_dttm->diffInHours($this->out_dttm ?? now());
    }
}
