{{-- Shown on patient edit to users without "edit patient entitlement": the values are display-only and are not submitted. --}}
@php
    $readonlyInputClass = 'w-full px-3 py-2 border rounded-md text-gray-700 bg-gray-100 cursor-not-allowed';
@endphp

<div class="mt-2 p-4 border border-gray-200 rounded-md bg-gray-50">
    <p class="text-sm text-gray-600 mb-3">
        Patient entitlement is locked. You do not have permission to change it.
    </p>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-gray-700 font-bold mb-2">Patient Entitlement</label>
            <input type="text" disabled class="{{ $readonlyInputClass }}"
                value="{{ $patient->government_non_gov ? 'Government / Entitled' : 'Private' }}">
        </div>

        <div class="md:col-span-2">
            <label class="block text-gray-700 font-bold mb-2">Government Department</label>
            <input type="text" disabled class="{{ $readonlyInputClass }}"
                value="{{ $patient->government_department?->name ?? 'None' }}">
        </div>

        @if ($patient->government_department_id == 95 && ($editableSehatSahulatIds ?? false))
            {{-- Issue New Chit: the Sehat Sahulat visit changes every visit, so its IDs stay editable. --}}
            <div>
                <label for="sehat_sahulat_visit_no" class="block text-red-500 font-bold mb-2">Visit ID # Sehat Sahulat Program</label>
                <input type="text" name="sehat_sahulat_visit_no" id="sehat_sahulat_visit_no"
                    value="{{ old('sehat_sahulat_visit_no') }}"
                    class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500"
                    placeholder="Enter Visit ID">
            </div>

            <div>
                <label for="sehat_sahulat_patient_id" class="block text-red-500 font-bold mb-2">Patient ID Sehat Sahulat Program</label>
                <input type="text" name="sehat_sahulat_patient_id" id="sehat_sahulat_patient_id"
                    value="{{ old('sehat_sahulat_patient_id', $patient->sehat_sahulat_patient_id) }}"
                    class="w-full px-3 py-2 border rounded-md text-gray-700 focus:outline-none focus:border-blue-500"
                    placeholder="Enter Patient ID">
            </div>
        @elseif ($patient->government_department_id == 95)
            <div>
                <label class="block text-gray-700 font-bold mb-2">Visit ID # Sehat Sahulat Program</label>
                <input type="text" disabled class="{{ $readonlyInputClass }}" value="{{ $patient->sehat_sahulat_visit_no }}">
            </div>

            <div>
                <label class="block text-gray-700 font-bold mb-2">Patient ID Sehat Sahulat Program</label>
                <input type="text" disabled class="{{ $readonlyInputClass }}" value="{{ $patient->sehat_sahulat_patient_id }}">
            </div>
        @elseif ($patient->government_non_gov)
            <div>
                <label class="block text-gray-700 font-bold mb-2">Card No</label>
                <input type="text" disabled class="{{ $readonlyInputClass }}" value="{{ $patient->government_card_no }}">
            </div>

            <div>
                <label class="block text-gray-700 font-bold mb-2">Designation</label>
                <input type="text" disabled class="{{ $readonlyInputClass }}" value="{{ $patient->designation }}">
            </div>
        @endif
    </div>
</div>

@section('custom_script')
    <script>
        const cnicInput = document.getElementById("cnic");
        if (cnicInput) {
            cnicInput.addEventListener("input", (event) => {
                let cnic = event.target.value;
                cnic = cnic.replace(/\D/g, "");
                cnic = cnic.slice(0, 13);
                cnic = cnic.replace(/(\d{5})(\d{7})(\d{1})/, "$1-$2-$3");
                event.target.value = cnic;
            });
        }

        const mobileInput = document.getElementById("mobile");
        if (mobileInput) {
            mobileInput.addEventListener("input", (event) => {
                let mobile = event.target.value;
                mobile = mobile.replace(/\D/g, "");
                mobile = mobile.slice(0, 11);
                mobile = mobile.replace(/(\d{4})(\d{7})/, "$1-$2");
                event.target.value = mobile;
            });
        }

        document.addEventListener("DOMContentLoaded", function () {
            document.getElementById("first_name")?.focus();
        });
    </script>
@endsection
