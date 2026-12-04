<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyStaffAttendanceLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'latitude.required' => 'Your GPS latitude is required to verify on-premise proximity.',
            'longitude.required' => 'Your GPS longitude is required to verify on-premise proximity.',
            'latitude.between' => 'Invalid latitude coordinate provided.',
            'longitude.between' => 'Invalid longitude coordinate provided.',
        ];
    }
}
