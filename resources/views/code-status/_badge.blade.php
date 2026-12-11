{{-- Badge du statut de réanimation. Paramètre : $codeStatus (CodeStatus|null) --}}
@php
    $csCategory = $codeStatus?->code_status_category ?? 'presume_full';
    $csClasses  = \App\Models\CodeStatus::COLORS[$csCategory] ?? 'bg-gray-100 text-gray-700 border-gray-300';
    $csLabel    = \App\Models\CodeStatus::SHORT_LABELS[$csCategory] ?? $csCategory;
@endphp
<span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border whitespace-nowrap {{ $csClasses }}"
      title="{{ $codeStatus?->code_status_name ?? 'Aucune décision saisie pendant ce séjour' }}">
    {{ $csLabel }}
</span>
