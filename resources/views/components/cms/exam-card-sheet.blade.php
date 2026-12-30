@props([
    'student',
    'session',
    'semester',
    'registrations',
    'carryovers',
    'cbtPin' => null,
    'isPinUnlocked' => false,
    'examOfficerSignature' => null,
    'interactivePin' => false,
])

@php
    $inst = $student->institution ?? $student->program?->institution ?? $student->program?->department?->institution;
    $qrData = "Exam Card\n"
        . "Student: {$student->matric_number}\n"
        . "PIN: {$cbtPin}\n"
        . 'Session: ' . ($session?->name ?? 'N/A') . "\n"
        . 'Semester: ' . ($semester?->name ?? 'N/A') . "\n"
        . 'Generated: ' . now()->format('Y-m-d H:i');
@endphp

<div {{ $attributes->merge(['class' => 'bg-white text-zinc-900 border-2 border-zinc-300 p-4 sm:p-6 shadow-sm rounded-xl print:shadow-none print:m-0 print:mt-0 print:p-3 print:border-2 print:border-black print:rounded-none']) }}>
    {{-- Card Header & Branding --}}
    <div class="flex items-center justify-between border-b-2 border-black pb-2 mb-4">
        <div class="flex gap-4 items-center">
            @if ($inst?->logo_path)
                <img src="{{ asset('storage/' . $inst->logo_path) }}" class="h-16 w-16 object-contain"
                    alt="Institution Logo">
            @else
                <div class="h-16 w-16 bg-zinc-100 border border-zinc-300 flex items-center justify-center">
                    <span class="text-[10px] uppercase font-bold text-zinc-400">LOGO</span>
                </div>
            @endif
            <div>
                <h1 class="text-lg md:text-xl font-black uppercase tracking-tight text-zinc-900 leading-tight">
                    {{ $inst?->name ?? config('app.name') }}
                </h1>
                <p class="text-[10px] md:text-xs font-bold uppercase text-zinc-600 tracking-widest mt-1">
                    {{ $inst?->address ?? 'Official Examination Card' }}
                </p>
            </div>
        </div>

        <div class="flex flex-col items-center justify-center">
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=80x80&data={{ urlencode($qrData) }}"
                alt="Verification QR Code" class="size-16 border border-zinc-300 p-0.5 bg-white">
            <span class="text-[7px] font-bold uppercase tracking-wide mt-1 text-zinc-800">Scan Verify</span>
        </div>
    </div>

    <div class="text-center mb-4">
        <h2 class="text-lg font-bold uppercase tracking-widest bg-zinc-900 text-white inline-block px-3 py-1 rounded-sm">
            {{ __('Student Examination Card') }}
        </h2>
        <div class="font-bold uppercase tracking-widest text-[10px] mt-2 text-zinc-900">
            {{ $session?->name }} Academic Session &bull; {{ ucfirst((string) $semester?->name) }} Semester
        </div>
    </div>

    {{-- Student Details --}}
    <div class="grid grid-cols-4 gap-4 mb-4 border-2 border-zinc-200 p-2 sm:p-3 rounded-sm">
        <div class="col-span-3 space-y-1">
            <div class="flex border-b border-dashed border-zinc-300 pb-0.5">
                <span class="w-28 font-bold uppercase text-[9px] tracking-wide text-zinc-500 whitespace-nowrap">{{ __('Full Name:') }}</span>
                <span class="font-bold uppercase text-xs w-full font-serif text-zinc-900">{{ $student->full_name }}</span>
            </div>
            <div class="flex border-b border-dashed border-zinc-300 pb-0.5">
                <span class="w-28 font-bold uppercase text-[9px] tracking-wide text-zinc-500 whitespace-nowrap">{{ __('Matric No:') }}</span>
                <span class="font-bold font-mono text-xs w-full text-zinc-900">{{ $student->matric_number }}</span>
            </div>
            <div class="flex border-b border-dashed border-zinc-300 pb-0.5 items-center">
                <span class="w-28 font-bold uppercase text-[9px] tracking-wide text-zinc-500 whitespace-nowrap">{{ __('CBT Login PIN:') }}</span>
                <div class="w-full">
                    @if (! $isPinUnlocked)
                        <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[8px] font-black uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-300 print:bg-zinc-200 print:text-zinc-800 print:border-zinc-400">
                            <flux:icon.lock-closed class="size-3" />
                            <span>{{ __('LOCKED (CONTACT EXAM OFFICE)') }}</span>
                        </div>
                    @elseif ($interactivePin)
                        <div x-data="{ revealed: false }" class="relative inline-block select-none cursor-pointer" @click="revealed = true">
                            {{-- Scratch foil layer --}}
                            <div x-show="!revealed" class="print:hidden flex items-center gap-1 px-2.5 py-0.5 rounded text-[8px] font-black uppercase tracking-widest bg-gradient-to-r from-zinc-300 via-zinc-200 to-zinc-400 text-zinc-800 border border-zinc-400 shadow-inner hover:from-zinc-200 hover:to-zinc-300 transition-all">
                                <flux:icon.sparkles class="size-3 text-zinc-600 animate-pulse" />
                                <span>{{ __('░░░░ CLICK TO SCRATCH PIN ░░░░') }}</span>
                            </div>

                            {{-- Uncovered PIN state --}}
                            <div x-show="revealed" x-cloak class="print:block flex items-center gap-1.5">
                                <span class="font-mono font-black tracking-widest text-[11px] text-zinc-900 bg-zinc-100 px-2 py-0.5 rounded border border-zinc-300">
                                    {{ $cbtPin }}
                                </span>
                                <span class="text-[7px] text-emerald-600 font-bold uppercase tracking-wider print:hidden">✓ Uncovered</span>
                            </div>

                            {{-- Print fallback --}}
                            <div class="hidden print:block font-mono font-bold text-[10px] text-black">
                                {{ $cbtPin }}
                            </div>
                        </div>
                    @else
                        <span class="font-mono font-black tracking-widest text-[11px] text-black bg-zinc-100 px-2 py-0.5 rounded border border-zinc-300 print:bg-transparent print:border-0 print:px-0">
                            {{ $cbtPin }}
                        </span>
                    @endif
                </div>
            </div>
            <div class="flex border-b border-dashed border-zinc-300 pb-0.5">
                <span class="w-28 font-bold uppercase text-[9px] tracking-wide text-zinc-500 whitespace-nowrap">{{ __('Department:') }}</span>
                <span class="font-bold uppercase text-[10px] w-full text-zinc-900">{{ $student->program?->department?->name }}</span>
            </div>
            <div class="flex border-b border-dashed border-zinc-300 pb-0.5">
                <span class="w-28 font-bold uppercase text-[9px] tracking-wide text-zinc-500 whitespace-nowrap">{{ __('Program:') }}</span>
                <span class="font-bold uppercase text-[10px] w-full text-zinc-900">{{ $student->program?->name }}</span>
            </div>
            <div class="flex pb-0.5 gap-4">
                <div class="flex flex-1 border-b border-dashed border-zinc-300">
                    <span class="w-16 font-bold uppercase text-[9px] tracking-wide text-zinc-500 whitespace-nowrap">{{ __('Level:') }}</span>
                    <span class="font-bold uppercase text-[10px] w-full text-zinc-900">{{ $session ? $student->currentLevel($session) : $student->entry_level }}</span>
                </div>
                <div class="flex flex-1 border-b border-dashed border-zinc-300">
                    <span class="w-16 font-bold uppercase text-[9px] tracking-wide text-zinc-500 whitespace-nowrap">{{ __('Gender:') }}</span>
                    <span class="font-bold uppercase text-[10px] w-full text-zinc-900">{{ $student->gender }}</span>
                </div>
            </div>
        </div>

        <div class="col-span-1 flex justify-end items-start border-l-2 border-zinc-200 pl-3">
            <div class="w-20 h-24 sm:w-24 sm:h-28 border-[3px] border-zinc-800 bg-zinc-50 flex items-center justify-center overflow-hidden">
                @if ($student->photo_path)
                    <img src="{{ $student->photo_url }}" class="w-full h-full object-cover" alt="{{ $student->full_name }}">
                @else
                    <span class="text-[8px] text-zinc-400 font-bold uppercase text-center align-middle">Passport<br>Photograph</span>
                @endif
            </div>
        </div>
    </div>

    {{-- Courses Table --}}
    <h3 class="font-black uppercase tracking-widest text-xs mb-1 border-b border-black inline-block pb-0.5 text-zinc-900">
        {{ __('Approved Courses For Examination') }}
    </h3>

    <table class="w-full text-[10px] border-collapse border-2 border-zinc-800 mb-4 text-zinc-900">
        <thead>
            <tr class="bg-zinc-200 print:bg-zinc-200">
                <th class="py-1 px-1 border border-zinc-800 uppercase font-bold text-[8px] tracking-wide w-8 text-center text-zinc-700 print:text-black">
                    S/N
                </th>
                <th class="py-1 px-1 border border-zinc-800 uppercase font-black text-[9px] tracking-wide w-20 text-zinc-800 print:text-black">
                    Course Code
                </th>
                <th class="py-1 px-2 border border-zinc-800 uppercase font-black text-[9px] tracking-wide text-left text-zinc-800 print:text-black">
                    Course Title
                </th>
                <th class="py-1 px-1 border border-zinc-800 uppercase font-black text-[8px] tracking-wide w-12 text-center text-zinc-800 print:text-black">
                    Units
                </th>
                <th class="py-1 px-2 border border-zinc-800 uppercase font-black text-[8px] tracking-wide w-24 text-center text-zinc-700 print:text-black">
                    Invigilator Sign
                </th>
            </tr>
        </thead>
        <tbody>
            @php $counter = 1; @endphp
            {{-- Normal Registrations --}}
            @foreach ($registrations as $reg)
                <tr>
                    <td class="py-1 px-1 border border-zinc-800 text-center font-semibold text-zinc-700 print:text-black">
                        {{ $counter++ }}
                    </td>
                    <td class="py-1 px-1 border border-zinc-800 font-mono font-bold">{{ $reg->course?->course_code }}</td>
                    <td class="py-1 px-2 border border-zinc-800 font-serif font-bold text-[10px] truncate max-w-[200px]">
                        {{ $reg->course?->title }}
                    </td>
                    <td class="py-1 px-1 border border-zinc-800 text-center font-bold">{{ $reg->course?->credit_unit }}</td>
                    <td class="py-1 px-2 border border-zinc-800 text-center"></td>
                </tr>
            @endforeach

            {{-- Carryovers Section --}}
            @if ($carryovers->isNotEmpty())
                <tr class="bg-zinc-100 print:bg-zinc-100">
                    <td colspan="5" class="py-0.5 px-2 border border-zinc-800 font-black uppercase tracking-wide text-[8px] italic text-zinc-700 print:text-black">
                        &#9660; Carryover Courses &#9660;
                    </td>
                </tr>
                @foreach ($carryovers as $reg)
                    <tr>
                        <td class="py-1 px-1 border border-zinc-800 text-center font-semibold text-red-700 print:text-black">
                            {{ $counter++ }}
                        </td>
                        <td class="py-1 px-1 border border-zinc-800 font-mono font-bold text-red-700 print:text-black">
                            {{ $reg->course?->course_code }}
                        </td>
                        <td class="py-1 px-2 border border-zinc-800 font-serif font-bold text-[10px] text-red-700 print:text-black truncate max-w-[200px]">
                            {{ $reg->course?->title }} *CO*
                        </td>
                        <td class="py-1 px-1 border border-zinc-800 text-center font-bold text-red-700 print:text-black">
                            {{ $reg->course?->credit_unit }}
                        </td>
                        <td class="py-1 px-2 border border-zinc-800 text-center"></td>
                    </tr>
                @endforeach
            @endif

            @if ($registrations->isEmpty() && $carryovers->isEmpty())
                <tr>
                    <td colspan="5" class="py-6 px-2 border border-zinc-800 text-center font-bold italic text-zinc-500">
                        No courses registered for the selected session and semester.
                    </td>
                </tr>
            @endif
        </tbody>
        @if ($registrations->isNotEmpty() || $carryovers->isNotEmpty())
            <tfoot>
                <tr class="bg-zinc-50 print:bg-zinc-50">
                    <td colspan="3" class="py-1 px-3 border border-zinc-800 text-right font-black uppercase tracking-widest text-[9px] text-zinc-700 print:text-black">
                        Total Units:
                    </td>
                    <td class="py-1 px-1 border border-zinc-800 text-center font-black text-xs">
                        {{ $registrations->sum(fn ($r) => $r->course?->credit_unit ?? 0) + $carryovers->sum(fn ($r) => $r->course?->credit_unit ?? 0) }}
                    </td>
                    <td class="px-1 border border-zinc-800"></td>
                </tr>
            </tfoot>
        @endif
    </table>

    {{-- Verification Signatures --}}
    <div class="mt-4 pt-2">
        <h4 class="font-bold uppercase text-[9px] tracking-widest mb-3 underline decoration-dashed underline-offset-4 text-zinc-900">
            Clearance & Approvals
        </h4>
        <div class="grid grid-cols-2 gap-8">
            <div class="text-center">
                <div class="h-14 sm:h-16 flex items-end justify-center mb-1.5">
                    @if ($student->signature_path)
                        <img src="{{ asset('storage/' . $student->signature_path) }}" class="h-12 max-w-[160px] object-contain" alt="Student Signature">
                    @endif
                </div>
                <div class="border-b border-black mb-1.5"></div>
                <span class="font-bold uppercase text-[9px] tracking-widest block text-zinc-700 print:text-black">
                    {{ __('Student\'s Signature & Date') }}
                </span>
            </div>
            <div class="text-center">
                <div class="h-14 sm:h-16 flex items-end justify-center mb-1.5">
                    @if ($examOfficerSignature)
                        <img src="{{ $examOfficerSignature }}" class="h-12 sm:h-14 max-w-[180px] object-contain" alt="Examination Officer Signature">
                    @endif
                </div>
                <div class="border-b border-black mb-1.5"></div>
                <span class="font-bold uppercase text-[10px] sm:text-[11px] tracking-widest block text-zinc-700 print:text-black">
                    {{ __('Examination Officer Signature, Stamp & Date') }}
                </span>
            </div>
        </div>
    </div>

    {{-- Exam Rules Instructions --}}
    <div class="mt-4 border-[1.5px] border-zinc-300 py-2 bg-zinc-50 print:bg-transparent px-3 rounded-sm">
        <h5 class="font-black uppercase text-[8px] tracking-widest mb-0.5 mt-0.5 underline text-zinc-800 print:text-black">
            Important Examination Instructions:
        </h5>
        <ol class="list-decimal pl-4 text-[7px] font-medium leading-tight font-serif space-y-0.5 text-zinc-700 print:text-black">
            <li>Students must present this Official Examination Card to the invigilator at every examination.</li>
            <li>The card MUST be duly signed and stamped by the designated signatories; otherwise, it is invalid.</li>
            <li>No student will be allowed into the examination hall without a valid Student ID Card and this Examination Card.</li>
            <li>Mutilation or unauthorized alteration of this card is an examination offense and will be strictly penalized.</li>
            <li>Students must be seated in the examination hall at least 30 minutes before the commencement of the exam.</li>
        </ol>
    </div>
</div>
