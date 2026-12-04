<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LookupStaffAttendanceRequest extends FormRequest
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
            'identifier' => ['required', 'string', 'max:150'],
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
            'identifier.required' => 'Enter your phone number, email address, or Staff ID.',
            'latitude.required' => 'GPS location verification is required before staff lookup.',
            'longitude.required' => 'GPS location verification is required before staff lookup.',
        ];
    }
}
