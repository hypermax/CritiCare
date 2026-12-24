<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Surveillance — {{ $hospitalization->patient->full_name }} (lit {{ $hospitalization->bed_number }})
            </h2>
            <a href="{{ route('patients.show', $hospitalization->patient_id) }}" class="text-sm text-indigo-600 hover:underline">
                &larr; Fiche patient
            </a>
        </div>
    </x-slot>

    @php
        $tableCols = ['heart_rate', 'sbp', 'dbp', 'map', 'respiratory_rate', 'spo2', 'temp_c', 'weight_kg', 'height_cm', 'intracranial_pressure', 'pulse_pressure_variation'];
        // Colonnes PIC/VPP/taille affichées seulement si au moins une valeur existe
        $usedCols = collect($tableCols)->filter(fn ($c) => ! in_array($c, ['weight_kg', 'height_cm', 'intracranial_pressure', 'pulse_pressure_variation'])
            || $readings->contains(fn ($r) => $r['values']->has($c)))->values();
        $user = auth()->user();
    @endphp

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg">{{ session('error') }}</div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex rounded-md border bg-white overflow-hidden text-sm">
                    @foreach ($periods as $value => $label)
                        <a href="{{ route('vitals.index', [$hospitalization, 'h' => $value]) }}"
                           class="px-3 py-1.5 {{ $hours === $value ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
                @if ($canRecord && $user->hasAnyRole(['ADMIN', 'SENIOR', 'JUNIOR', 'INTERN', 'NURSE']))
                    <a href="{{ route('vitals.create', $hospitalization) }}"
                       class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500">
                        + Nouveau relevé
                    </a>
                @endif
            </div>

            @if (empty($series))
                <div class="bg-white shadow-sm rounded-lg p-8 text-center text-gray-500">
                    Aucun signe vital sur cette période.
                </div>
            @else
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-white shadow-sm rounded-lg p-4">
                        <h3 class="font-semibold text-gray-700 mb-2">Hémodynamique</h3>
                        <div class="relative h-72"><canvas id="chart-hemo"></canvas></div>
                    </div>
                    <div class="bg-white shadow-sm rounded-lg p-4">
                        <h3 class="font-semibold text-gray-700 mb-2">Respiratoire et température</h3>
                        <div class="relative h-72"><canvas id="chart-resp"></canvas></div>
                    </div>
                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-gray-700 mb-1">Relevés</h3>
                <p class="text-xs text-gray-500 mb-4">Du plus récent au plus ancien. Une mesure barrée reste visible mais n’est plus prise en compte.</p>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 border-b">
                                <th class="py-2 pr-4">Heure</th>
                                @foreach ($usedCols as $col)
                                    <th class="pr-4 whitespace-nowrap">{{ $categories[$col]['short'] }} <span class="font-normal text-xs">({{ $categories[$col]['unit'] }})</span></th>
                                @endforeach
                                <th class="pr-4">PA</th>
                                <th>Saisi par</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($readings as $reading)
                                <tr class="border-b align-top">
                                    <td class="py-2 pr-4 whitespace-nowrap">{{ $reading['taken_at']->format('d/m H:i') }}</td>
                                    @foreach ($usedCols as $col)
                                        @php $v = $reading['values']->get($col); @endphp
                                        <td class="pr-4 whitespace-nowrap">
                                            @if ($v)
                                                <span class="{{ $v->entered_in_error_at ? 'line-through text-gray-400' : 'font-semibold' }}"
                                                      title="{{ $v->entered_in_error_at ? 'Barrée le '.$v->entered_in_error_at->format('d/m H:i').' par '.($v->errorMarker->name ?? '—') : 'Saisie le '.$v->recorded_dttm->format('d/m H:i') }}">
                                                    {{ $v->display_value }}
                                                </span>
                                                @if (! $v->entered_in_error_at && ($v->created_by === $user->id || $user->hasAnyRole(['ADMIN', 'SENIOR'])))
                                                    <form method="POST" action="{{ route('vitals.error', [$hospitalization, $v]) }}" class="inline"
                                                          onsubmit="return confirm('Barrer cette mesure comme erronée ?');">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="text-xs text-gray-400 hover:text-red-600" title="Barrer (saisie erronée)">&times;</button>
                                                    </form>
                                                @endif
                                            @else
                                                <span class="text-gray-300">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="pr-4 text-xs text-gray-500">
                                        {{ ['cuff' => 'Brassard', 'arterial' => 'Artérielle'][$reading['site']] ?? '' }}
                                    </td>
                                    <td class="text-xs text-gray-500">{{ $reading['author'] ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $usedCols->count() + 3 }}" class="py-4 text-center text-gray-400">Aucun relevé sur cette période.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @if (! empty($series))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (!window.Chart) return;
                const series = @json($series);
                const xMin = {{ $rangeStart }}, xMax = {{ $rangeEnd }};
                const fmt = ms => {
                    const d = new Date(ms);
                    const p = n => String(n).padStart(2, '0');
                    return p(d.getDate()) + '/' + p(d.getMonth() + 1) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
                };
                const ds = (key, label, color, axis = 'y', dash = []) => ({
                    label, data: series[key] || [], borderColor: color, backgroundColor: color,
                    yAxisID: axis, borderDash: dash, tension: 0.2, pointRadius: 3, spanGaps: true,
                });
                const base = (scales) => ({
                    responsive: true, maintainAspectRatio: false, parsing: true,
                    interaction: { mode: 'nearest', intersect: false },
                    plugins: { tooltip: { callbacks: { title: items => fmt(items[0].parsed.x) } } },
                    scales: Object.assign({
                        x: { type: 'linear', min: xMin, max: xMax, ticks: { callback: v => fmt(v), maxTicksLimit: 8 } },
                    }, scales),
                });

                new Chart(document.getElementById('chart-hemo'), {
                    type: 'line',
                    data: { datasets: [
                        ds('heart_rate', 'FC (bpm)', '#16a34a'),
                        ds('sbp', 'PAS (mmHg)', '#dc2626'),
                        ds('map', 'PAM (mmHg)', '#7c3aed', 'y', [6, 4]),
                        ds('dbp', 'PAD (mmHg)', '#f97316'),
                    ].filter(d => d.data.length) },
                    options: base({ y: { suggestedMin: 30, suggestedMax: 180 } }),
                });

                new Chart(document.getElementById('chart-resp'), {
                    type: 'line',
                    data: { datasets: [
                        ds('spo2', 'SpO2 (%)', '#2563eb'),
                        ds('respiratory_rate', 'FR (/min)', '#0891b2'),
                        ds('temp_c', 'T° (°C)', '#b45309', 'y1'),
                    ].filter(d => d.data.length) },
                    options: base({
                        y: { suggestedMin: 0, suggestedMax: 100, title: { display: true, text: 'SpO2 / FR' } },
                        y1: { position: 'right', suggestedMin: 35, suggestedMax: 41, grid: { drawOnChartArea: false }, title: { display: true, text: '°C' } },
                    }),
                });
            });
        </script>
    @endif
</x-app-layout>
