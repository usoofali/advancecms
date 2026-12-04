<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreStaffAttendanceCheckInRequest extends FormRequest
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
            'staff_id' => ['required', 'integer', 'exists:staff,id'],
            'course_allocation_id' => ['required', 'integer', 'exists:course_allocations,id'],
            'combined_allocation_ids' => ['nullable', 'array'],
            'combined_allocation_ids.*' => ['integer', 'exists:course_allocations,id'],
            'duration_hours' => ['required', 'integer', 'in:1,2'],
            'password' => ['required', 'string'],
            'photo_base64' => [
                'required',
                'string',
                'max:200000',
                'regex:/^data:image\/(jpeg|jpg|png|webp);base64,[A-Za-z0-9+\/=]+$/',
            ],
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
            'staff_id.required' => 'Please identify your staff profile first.',
            'course_allocation_id.required' => 'Please select the course for this lecture check-in.',
            'duration_hours.in' => 'Lecture duration must be either 1 hour or 2 hours.',
            'password.required' => 'Enter your portal password to confirm your identity.',
            'photo_base64.required' => 'A live face snapshot is required to complete attendance check-in.',
            'photo_base64.max' => 'The captured face snapshot is too large; please retake the photo.',
            'photo_base64.regex' => 'Invalid camera snapshot format.',
        ];
    }
}
