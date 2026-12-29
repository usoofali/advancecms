<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Student;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print Student List')] class extends Component
{
    public $institution_id;

    public $department_id;

    public $program_id;

    public $level;

    public $batch;

    public $status;

    public string $search = '';

    public ?Institution $institution = null;

    public function mount()
    {
        $this->institution_id = request('institution_id');
        $this->department_id = request('department_id');
        $this->program_id = request('program_id');
        $this->level = request('level');
        $this->batch = request('batch');
        $this->status = request('status');
        $this->search = request('search', '');

        $this->institution = Institution::find($this->institution_id ?: auth()->user()->institution_id);
    }

    public function students()
    {
        $activeSession = AcademicSession::where('status', 'active')->first();

        return Student::query()
            ->with(['program.department.institution'])
            ->when($this->institution_id ?: auth()->user()->institution_id, fn ($q, $id) => $q->where('institution_id', $id))
            ->when($this->department_id, function ($q) {
                $q->whereHas('program', fn ($pq) => $pq->where('department_id', $this->department_id));
            })
            ->when($this->program_id, fn ($q) => $q->where('program_id', $this->program_id))
            ->when($this->level, function ($q) use ($activeSession) {
                if ($this->level === 'alumni') {
                    if ($activeSession) {
                        $startYear = Student::sessionStartYear($activeSession);

                        return $q->whereRaw('entry_level + (CAST(? AS SIGNED) - CAST(admission_year AS SIGNED)) * 100 > 300', [
                            $startYear,
                        ]);
                    }

                    return $q->where('entry_level', '>', 300);
                }

                if ($activeSession) {
                    return $q->atLevel($this->level, $activeSession);
                }

                return $q->where('entry_level', $this->level);
            })
            ->when($this->batch, function ($q) {
                if ($this->batch === 'A') {
                    $q->where(fn ($sq) => $sq->where('batch', 'A')->orWhereNull('batch')->orWhere('batch', ''));
                } else {
                    $q->where('batch', $this->batch);
                }
            })
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->search, function ($q) {
                $q->where(function ($sq) {
                    $sq->where('first_name', 'like', "%{$this->search}%")
                        ->orWhere('last_name', 'like', "%{$this->search}%")
                        ->orWhere('matric_number', 'like', "%{$this->search}%");
                });
            })
            ->get()
            ->sort(function (Student $a, Student $b): int {
                $batchA = strtoupper(trim((string) ($a->batch ?? '')));
                $batchB = strtoupper(trim((string) ($b->batch ?? '')));
                $batchA = $batchA !== '' ? $batchA : 'A';
                $batchB = $batchB !== '' ? $batchB : 'A';

                if ($batchA !== $batchB) {
                    return strcmp($batchA, $batchB);
                }

                [$prefixA, $serialA] = $this->parseMatricSortKey((string) $a->matric_number);
                [$prefixB, $serialB] = $this->parseMatricSortKey((string) $b->matric_number);

                $prefixComparison = strnatcasecmp($prefixA, $prefixB);
                if ($prefixComparison !== 0) {
                    return $prefixComparison;
                }

                if ($serialA !== $serialB) {
                    return $serialA <=> $serialB;
                }

                $matricComparison = strnatcasecmp((string) $a->matric_number, (string) $b->matric_number);
                if ($matricComparison !== 0) {
                    return $matricComparison;
                }

                return $a->id <=> $b->id;
            })
            ->values();
    }

    /**
     * Extract the matric prefix and trailing numeric serial number for natural numeric sorting.
     *
     * @return array{0: string, 1: int}
     */
    protected function parseMatricSortKey(string $matricNumber): array
    {
        $normalized = strtoupper(trim($matricNumber));

        if (preg_match('/^(.*?)(\d+)(?:\/[A-Z]+)?$/', $normalized, $matches) === 1) {
            return [$matches[1], (int) $matches[2]];
        }

        return [$normalized, PHP_INT_MAX];
    }

    public function getHeader()
    {
        $parts = [];
        if ($this->institution_id) {
            $parts[] = Institution::find($this->institution_id)?->name;
        }
        if ($this->department_id) {
            $parts[] = Department::find($this->department_id)?->name;
        }
        if ($this->program_id) {
            $parts[] = Program::find($this->program_id)?->name;
        }
        if ($this->level) {
            $parts[] = $this->level === 'alumni' ? 'Alumni (>300 Level)' : 'Level '.$this->level;
        }
        if ($this->batch) {
            $parts[] = 'Batch '.$this->batch;
        }
        if ($this->status) {
            $parts[] = ucfirst($this->status);
        }

        return ! empty($parts) ? implode(' - ', $parts) : 'All Students';
    }
    public function getPrintFilename(): string
    {
        $program = $this->program_id ? Program::find($this->program_id) : null;
        $department = $this->department_id ? Department::find($this->department_id) : null;

        return \App\Support\PrintFilename::make([
            'Students-List',
            $this->institution?->acronym ?: $this->institution?->name,
            $department?->name,
            $program ? ($program->acronym ?: $program->name) : null,
            $this->level ? ($this->level === 'alumni' ? 'Alumni' : $this->level.'L') : null,
            $this->batch ? 'Batch-'.$this->batch : null,
            $this->status ? ucfirst($this->status) : null,
            trim($this->search) !== '' ? 'Search-'.$this->search : null,
        ], 'Students-List');
    }
};
?>

@php $printFilename = $this->getPrintFilename(); @endphp

<div class="p-8 bg-white text-zinc-900 min-h-screen print:p-0 print:min-h-0 print:h-auto" data-print-title="{{ $printFilename }}" data-print-title-immediate>
    <div class="flex flex-col items-center mb-8 border-b-2 border-black pb-4 text-center">
        @if($this->institution?->logo_path)
            <img src="{{ asset('storage/' . $this->institution->logo_path) }}" class="h-20 w-20 object-contain mb-4" alt="Institution Logo">
        @endif
        <h1 class="text-2xl font-black uppercase tracking-tight text-black">{{ $this->institution?->name ?? config('app.name') }}</h1>
        <h2 class="text-lg font-bold uppercase tracking-widest text-zinc-700">Student Enrollment List</h2>
        <div class="mt-2 text-sm font-medium text-zinc-800">
            {{ $this->getHeader() }}
        </div>
        <div class="mt-1 text-xs text-zinc-600">
            Generated on: {{ now()->format('M d, Y H:i A') }}
        </div>
    </div>

    <table class="w-full text-sm border-collapse border border-zinc-400 text-zinc-900">
        <thead>
            <tr class="bg-zinc-100 text-zinc-900">
                <th class="border border-zinc-400 px-3 py-2 text-left font-bold">S/N</th>
                <th class="border border-zinc-400 px-3 py-2 text-left font-bold">Matric Number</th>
                <th class="border border-zinc-400 px-3 py-2 text-left font-bold">Full Name</th>
                <th class="border border-zinc-400 px-3 py-2 text-left font-bold">Program</th>
                <th class="border border-zinc-400 px-3 py-2 text-left font-bold">Level</th>
                <th class="border border-zinc-400 px-3 py-2 text-left font-bold">Batch</th>
                <th class="border border-zinc-400 px-3 py-2 text-left font-bold">Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($this->students() as $index => $student)
                <tr class="text-zinc-900">
                    <td class="border border-zinc-400 px-3 py-2">{{ $index + 1 }}</td>
                    <td class="border border-zinc-400 px-3 py-2 font-mono uppercase font-bold text-black">{{ $student->matric_number }}
                    </td>
                    <td class="border border-zinc-400 px-3 py-2 uppercase">{{ $student->full_name }}</td>
                    <td class="border border-zinc-400 px-3 py-2 uppercase text-xs">{{ $student->program->acronym }}</td>
                    <td class="border border-zinc-400 px-3 py-2">
                        @php $activeSession = \App\Models\AcademicSession::where('status', 'active')->first(); @endphp
                        {{ $activeSession ? $student->currentLevel($activeSession) : $student->entry_level }}L
                    </td>
                    <td class="border border-zinc-400 px-3 py-2 uppercase font-medium">{{ $student->batch ? 'Batch ' . $student->batch : '-' }}</td>
                    <td class="border border-zinc-400 px-3 py-2 uppercase">{{ $student->status }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="mt-8 pt-8 flex justify-between text-sm text-zinc-900">
        <div class="border-t border-black w-48 text-center pt-2 italic">Registrar Signature</div>
        <div class="border-t border-black w-48 text-center pt-2 italic">Date</div>
    </div>

    <style>
        @media print {
            *, *::before, *::after {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }

            .no-print {
                display: none !important;
            }

            body {
                padding: 0;
                margin: 0;
                background-color: white !important;
                background-image: none !important;
                color: black !important;
            }

            @page {
                margin: 1cm;
            }
        }
    </style>

    <div class="mt-10 no-print flex justify-center">
        <flux:button variant="primary" icon="printer" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})">Print Report</flux:button>
    </div>
</div>