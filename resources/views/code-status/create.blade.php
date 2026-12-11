<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Statut de réanimation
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
                        <dt class="text-gray-500">Lit</dt>
                        <dd class="font-semibold">{{ $hospitalization->bed_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Statut actuel</dt>
                        <dd>@include('code-status._badge', ['codeStatus' => $current])</dd>
                    </div>
                </dl>
            </div>

            <div class="bg-white shadow rounded-lg p-6">
                <form method="POST" action="{{ route('code-status.store', $hospitalization) }}">
                    @csrf

                    <h3 class="text-lg font-semibold text-gray-700 mb-4">Décision</h3>

                    <div class="space-y-2 mb-4">
                        @foreach ($choices as $value => $label)
                            <label class="flex items-start p-3 border rounded-lg cursor-pointer hover:bg-indigo-50 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                                <input type="radio" name="code_status_category" value="{{ $value }}" class="mt-1"
                                       @checked(old('code_status_category') === $value) required>
                                <span class="ml-3 text-sm font-semibold text-gray-800">{{ $label }}</span>
                            </label>
                        @endforeach
                        <x-input-error :messages="$errors->get('code_status_category')" class="mt-1" />
                    </div>

                    <div class="mb-4 {{ old('code_status_category') === 'other' ? '' : 'hidden' }}" id="other-block">
                        <x-input-label for="other_label" value="Limitation décidée (obligatoire si « Autre »)" />
                        <x-text-input id="other_label" name="other_label" type="text" maxlength="150" class="mt-1 block w-full"
                                      :value="old('other_label')" placeholder="Ex. : pas d’épuration extrarénale, pas de catécholamines" />
                        <x-input-error :messages="$errors->get('other_label')" class="mt-1" />
                    </div>

                    <div class="mb-4">
                        <x-input-label for="comment" value="Contexte de la décision (facultatif)" />
                        <textarea id="comment" name="comment" rows="3" maxlength="1000"
                                  class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                  placeholder="Ex. : décision collégiale, famille informée">{{ old('comment') }}</textarea>
                        <x-input-error :messages="$errors->get('comment')" class="mt-1" />
                    </div>

                    <div class="mb-6">
                        <x-input-label for="start_dttm" value="Date et heure de la décision (vide = maintenant)" />
                        <x-text-input id="start_dttm" name="start_dttm" type="datetime-local" class="mt-1 block w-full"
                                      :value="old('start_dttm')" max="{{ now()->format('Y-m-d\TH:i') }}" />
                        <x-input-error :messages="$errors->get('start_dttm')" class="mt-1" />
                    </div>

                    <div class="bg-amber-50 border border-amber-300 text-amber-800 px-4 py-3 rounded-lg mb-6 text-sm">
                        La décision est enregistrée à votre nom et ne peut pas être modifiée. Pour la changer, saisissez une nouvelle décision.
                    </div>

                    <div class="flex items-center justify-between">
                        <a href="{{ route('patients.show', $hospitalization->patient_id) }}" class="text-sm text-gray-600 hover:text-gray-900 underline">
                            Annuler
                        </a>
                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500">
                            Enregistrer la décision
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const radios     = document.querySelectorAll('input[name="code_status_category"]');
            const otherBlock = document.getElementById('other-block');
            const otherInput = document.getElementById('other_label');

            function toggleOther() {
                const checked = document.querySelector('input[name="code_status_category"]:checked');
                const isOther = checked && checked.value === 'other';
                otherBlock.classList.toggle('hidden', !isOther);
                otherInput.required = isOther;
            }

            radios.forEach(radio => radio.addEventListener('change', toggleOther));
            toggleOther();
        });
    </script>
</x-app-layout>
