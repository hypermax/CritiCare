<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Hospitalization extends Model
{
    protected $fillable = [
        'patient_id',
        'bed_number',
        'admission_dttm',
        'admission_diagnosis',
        'admission_source',
        'status',
        'discharge_dttm',
        'discharge_destination',
        'created_by',
    ];

    protected $casts = [
        'admission_dttm' => 'datetime',
        'discharge_dttm' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** Mouvements (segments CLIF « adt »), du plus ancien au plus récent. */
    public function adtMovements(): HasMany
    {
        return $this->hasMany(Adt::class)->orderBy('in_dttm')->orderBy('id');
    }

    /** Segment de localisation en cours (out_dttm vide). */
    public function currentAdt(): HasOne
    {
        return $this->hasOne(Adt::class)->whereNull('out_dttm')->latestOfMany('in_dttm');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'active'      => 'Hospitalisé',
            'deceased'    => 'Décédé',
            'transferred' => 'Transféré',
            default       => $this->status,
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'active'      => 'success',
            'deceased'    => 'danger',
            'transferred' => 'primary',
            default       => 'secondary',
        };
    }
}
