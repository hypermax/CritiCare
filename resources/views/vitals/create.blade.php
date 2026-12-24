<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Nouveau relevé — {{ $hospitalization->patient->full_name }} (lit {{ $hospitalization->bed_number }})
        </h2>
    </x-slot>

    @php
        $field = function (string $key) use ($categories) {
            return $categories[$key];
        };
        $groups = [
            'Hémodynamique' => ['heart_rate', 'sbp', 'dbp', 'map'],
            'Respiratoire et température' => ['respiratory_rate', 'spo2', 'temp_c'],
            'Mensurations' => ['weight_kg', 'height_cm'],
        ];
        $advanced = ['intracranial_pressure', 'pulse_pressure_variation'];
        $hasAdvanced = collect($advanced)->contains(fn ($k) => filled(old("values.$k")));
    @endphp

    <div class="py-6">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow rounded-lg p-6">
                <form method="POST" action="{{ route('vitals.store', $hospitalization) }}">
                    @csrf

                    <p class="text-sm text-gray-500 mb-4">Renseignez seulement les paramètres mesurés ; les champs vides sont ignorés. Virgule ou point acceptés (37,5).</p>
                    <x-input-error :messages="$errors->get('values')" class="mb-4" />

                    <div class="mb-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="measured_dttm" value="Heure de la mesure (vide = maintenant)" />
                            <x-text-input id="measured_dttm" name="measured_dttm" type="datetime-local" class="mt-1 block w-full"
                                          :value="old('measured_dttm')" max="{{ now()->format('Y-m-d\TH:i') }}" />
                            <x-input-error :messages="$errors->get('measured_dttm')" class="mt-1" />
                        </div>
                    </div>

                    @foreach ($groups as $title => $keys)
                        <h3 class="font-semibold text-gray-700 mb-2">{{ $title }}</h3>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
                            @foreach ($keys as $key)
                                @php $def = $field($key); @endphp
                                <div>
                                    <x-input-label for="v_{{ $key }}" value="{{ $def['short'] }} ({{ $def['unit'] }})" />
                                    <x-text-input id="v_{{ $key }}" name="values[{{ $key }}]" type="text" inputmode="decimal"
                                                  class="mt-1 block w-full" :value="old('values.'.$key)"
                                                  title="{{ $def['label'] }} — {{ $def['min'] }} à {{ $def['max'] }} {{ $def['unit'] }}" />
                                    <x-input-error :messages="$errors->get('values.'.$key)" class="mt-1" />
                                </div>
                            @endforeach
                        </div>
                        @if ($title === 'Hémodynamique')
                            <div class="mb-6">
                                <span class="block text-sm font-medium text-gray-700 mb-1">Mesure de la PA</span>
                                <div class="flex flex-wrap gap-4 text-sm">
                                    @foreach ($bpSites as $value => $label)
                                        <label class="inline-flex items-center gap-2">
                                            <input type="radio" name="meas_site_name" value="{{ $value }}"
                                                   @checked(old('meas_site_name', 'cuff') === $value)>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach

                    <details class="mb-6 border rounded-lg p-3" @if($hasAdvanced) open @endif>
                        <summary class="cursor-pointer font-semibold text-gray-700">Monitorage avancé (PIC, VPP)</summary>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-3">
                            @foreach ($advanced as $key)
                                @php $def = $field($key); @endphp
                                <div>
                                    <x-input-label for="v_{{ $key }}" value="{{ $def['short'] }} ({{ $def['unit'] }})" />
                                    <x-text-input id="v_{{ $key }}" name="values[{{ $key }}]" type="text" inputmode="decimal"
                                                  class="mt-1 block w-full" :value="old('values.'.$key)"
                                                  title="{{ $def['label'] }}" />
                                    <x-input-error :messages="$errors->get('values.'.$key)" class="mt-1" />
                                </div>
                            @endforeach
                        </div>
                    </details>

                    <div class="flex items-center justify-between">
                        <a href="{{ route('vitals.index', $hospitalization) }}" class="text-sm text-gray-600 hover:text-gray-900 underline">Annuler</a>
                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500">
                            Enregistrer le relevé
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
