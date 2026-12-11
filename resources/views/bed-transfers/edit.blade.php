<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Changement de lit
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">

            <div class="bg-white shadow rounded-lg p-6 mb-6">
                <h3 class="text-lg font-semibold text-gray-700 mb-3">Patient concerné</h3>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-gray-500">Nom</dt>
                        <dd class="font-semibold">{{ $hospitalization->patient->full_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">IPP</dt>
                        <dd class="font-semibold">{{ $hospitalization->patient->record_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Lit actuel</dt>
                        <dd class="font-semibold">{{ $hospitalization->bed_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Admis le</dt>
                        <dd class="font-semibold">{{ $hospitalization->admission_dttm->format('d/m/Y H:i') }}</dd>
                    </div>
                </dl>
            </div>

            <div class="bg-white shadow rounded-lg p-6">
                <form method="POST" action="{{ route('bed-transfers.update', $hospitalization) }}">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <x-input-label for="bed_number" value="Nouveau lit *" />
                            <select id="bed_number" name="bed_number" required
                                    class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                <option value="">— Choisir —</option>
                                @for ($i = 1; $i <= $bedCount; $i++)
                                    @php $occupied = in_array((string) $i, $occupiedBeds, true); @endphp
                                    <option value="{{ $i }}" @disabled($occupied) @selected(old('bed_number') == $i)>
                                        Lit {{ $i }}{{ (string) $i === (string) $hospitalization->bed_number ? ' — lit actuel' : ($occupied ? ' — occupé' : '') }}
                                    </option>
                                @endfor
                            </select>
                            <x-input-error :messages="$errors->get('bed_number')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="room_id" value="Chambre (facultatif)" />
                            <x-text-input id="room_id" name="room_id" type="text" maxlength="30" class="mt-1 block w-full"
                                          :value="old('room_id')" placeholder="Ex. : Box 3" />
                            <x-input-error :messages="$errors->get('room_id')" class="mt-1" />
                        </div>
                    </div>

                    <div class="mb-6">
                        <x-input-label for="moved_at" value="Heure du changement (vide = maintenant)" />
                        <x-text-input id="moved_at" name="moved_at" type="datetime-local" class="mt-1 block w-full"
                                      :value="old('moved_at')" max="{{ now()->format('Y-m-d\TH:i') }}" />
                        <x-input-error :messages="$errors->get('moved_at')" class="mt-1" />
                    </div>

                    <div class="flex items-center justify-between">
                        <a href="{{ route('patients.show', $hospitalization->patient_id) }}" class="text-sm text-gray-600 hover:text-gray-900 underline">
                            Annuler
                        </a>
                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500">
                            Valider le changement
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</x-app-layout>
