<?php

namespace App\Http\Requests\Requirements;

use App\Enums\RequirementStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateRequirementRequest extends FormRequest
{
    /**
     * Authorize before validating so other users get a 404 instead of validation hints.
     */
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('requirement'));

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(RequirementStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Pilih status persyaratan.',
            'status.enum' => 'Status persyaratan tidak dikenal.',
        ];
    }
}
