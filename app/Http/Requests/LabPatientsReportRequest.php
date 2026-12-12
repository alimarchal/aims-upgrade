<?php

namespace App\Http\Requests;

use App\Http\Controllers\LabPatientsReportController;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LabPatientsReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'in:custom,today,yesterday,current_week,current_month,last_month,current_year'],
            'start_date' => ['nullable', 'date', 'required_with:end_date'],
            'end_date' => ['nullable', 'date', 'required_with:start_date', 'after_or_equal:start_date'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', Rule::in(LabPatientsReportController::LAB_FEE_CATEGORY_IDS)],
            'test_ids' => ['nullable', 'array'],
            'test_ids.*' => ['integer', Rule::exists('fee_types', 'id')->whereIn('fee_category_id', LabPatientsReportController::LAB_FEE_CATEGORY_IDS)],
            'sex' => ['nullable', 'in:0,1'],
            'age_from' => ['nullable', 'integer', 'min:0', 'max:150'],
            'age_to' => ['nullable', 'integer', 'min:0', 'max:150', 'gte:age_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:100'],
            'issued_by' => ['nullable', 'integer', 'exists:users,id'],
            'registered_by' => ['nullable', 'integer', 'exists:users,id'],
            'output' => ['nullable', 'in:screen,pdf'],
            'download_token' => ['nullable', 'alpha_dash', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'end_date.after_or_equal' => 'End date must be on or after the start date.',
            'age_to.gte' => 'Age "to" must be the same as or more than age "from".',
            'category_ids.*.in' => 'Only lab categories can be selected.',
            'test_ids.*.exists' => 'Only lab tests can be selected.',
            'output.in' => 'Output must be screen or pdf.',
        ];
    }

    public function hasDateRange(): bool
    {
        return $this->filled('start_date') && $this->filled('end_date');
    }

    /**
     * The validated filters, with empty values removed.
     *
     * @return array{category_ids?: list<int>, test_ids?: list<int>, sex?: string, age_from?: int, age_to?: int, search?: string, address?: string, issued_by?: int, registered_by?: int}
     */
    public function filters(): array
    {
        $filters = collect($this->safe()->only([
            'category_ids', 'test_ids', 'sex', 'age_from', 'age_to', 'search', 'address', 'issued_by', 'registered_by',
        ]))->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value);

        return $filters
            ->reject(fn (mixed $value): bool => $value === null || $value === '' || $value === [])
            ->map(fn (mixed $value, string $key): mixed => match ($key) {
                'category_ids', 'test_ids' => array_values(array_map('intval', $value)),
                'age_from', 'age_to', 'issued_by', 'registered_by' => (int) $value,
                default => $value,
            })
            ->all();
    }
}
