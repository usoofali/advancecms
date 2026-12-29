<?php

use App\Models\Student;
use App\ViewModels\AdmissionLetterPayload;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admission Letter')] #[Layout('layouts.guest')] class extends Component
{
    public Student $student;

    /** @var array<string, mixed> */
    public array $letter = [];

    public function mount(Student $student): void
    {
        Gate::authorize('applications.print_letter');

        $user = auth()->user();
        if ($user->hasRole('Student') && $user->email !== $student->email) {
            abort(403, 'Unauthorized. You can only view your own admission letter.');
        }

        if ($user->institution_id && $student->institution_id !== $user->institution_id) {
            abort(403, 'Unauthorized. This student record belongs to another institution.');
        }

        $this->student = $student->load(['institution', 'program.department']);
        $this->letter = AdmissionLetterPayload::fromStudent($this->student);
    }
}; ?>

@php
    $printFilename = \App\Support\PrintFilename::make([
        'Admission-Letter',
        $student->matric_number,
        $student->full_name,
    ], 'Admission-Letter');
@endphp

<div data-print-title="{{ $printFilename }}" data-print-title-immediate>
    <x-admission-letter.sheet :letter="$letter" :print-filename="$printFilename" />
</div>
