<?php

namespace App\Http\Requests;

use App\Models\Patient;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePatientRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Users without "edit patient entitlement" keep the patient's current
     * entitlement: whatever they submit for those fields is replaced.
     */
    protected function prepareForValidation(): void
    {
        $patient = $this->route('patient');

        if ($patient instanceof Patient && $this->user()?->cannot('edit patient entitlement')) {
            $this->merge($patient->only(Patient::ENTITLEMENT_ATTRIBUTES));
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => 'required',
            'mobile' => 'required',
            'government_non_gov' => 'required',
        ];
    }
}
