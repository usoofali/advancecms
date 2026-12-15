@props([
    'template',
    'item' => null,
    'institution' => null,
    'preview' => false,
    'uid' => 'sheet',
])

@php
    $inst = $institution ?? $template->institution;
    $accent = $template->accent_color ?: '#7C2456';
    $cleanHex = ltrim($accent, '#');
    if (strlen($cleanHex) === 3) {
        $cleanHex = $cleanHex[0].$cleanHex[0].$cleanHex[1].$cleanHex[1].$cleanHex[2].$cleanHex[2];
    }
    $r = strlen($cleanHex) === 6 ? round(hexdec(substr($cleanHex, 0, 2)) / 255, 4) : 0.486;
    $g = strlen($cleanHex) === 6 ? round(hexdec(substr($cleanHex, 2, 2)) / 255, 4) : 0.141;
    $b = strlen($cleanHex) === 6 ? round(hexdec(substr($cleanHex, 4, 2)) / 255, 4) : 0.337;

    $paperSize = $template->paper_size ?? 'a4_landscape';
    $isFrontOnly = $paperSize === 'a4_portrait_front';
    $isA3 = $paperSize === 'a3_landscape';

    $headerTitle = $template->header_title ?: ($inst?->name ?? config('app.name'));
    $affiliationText = $template->affiliation_text;
    $addressText = $template->address_text ?: ($inst?->address ?? '');
    $watermarkBase = trim((string) ($template->watermark_text ?: $headerTitle));
    $watermarkSingle = strtoupper($watermarkBase).'-';
    $patternWidth = max(48, (int) round(mb_strlen($watermarkSingle) * 2.48));
    $patternHeight = 5.4;

    $primaryLogoPath = $template->resolvedPrimaryLogoPath($inst);
    $primaryLogoUrl = $primaryLogoPath ? \Illuminate\Support\Facades\Storage::url($primaryLogoPath) : null;
    $secondaryLogoUrl = $template->secondary_logo_url;
    $backCrestPath = $template->resolvedBackCrestPath($inst);
    $backCrestUrl = $backCrestPath ? \Illuminate\Support\Facades\Storage::url($backCrestPath) : null;

    $instructions = is_array($template->instructions) && count($template->instructions) > 0
        ? array_values($template->instructions)
        : \App\Models\BookletTemplate::defaultInstructions();

    $examinerRows = max(10, min(32, (int) ($template->examiner_rows ?: 24)));
    $questionBoxes = max(6, min(16, (int) ($template->question_boxes ?: 12)));

    $serialNumber = $item?->serial_number ?? $template->formatSerial((int) ($template->next_serial_number ?: 1));
    $admNo = $item?->admission_number ?? '';
    $candidateName = $item?->candidate_name ?? '';
    $departmentName = $item?->department_name ?? '';
    $examCode = $item?->exam_code ?? '';
    $paper = $item?->paper ?? '';
    $levelSet = $item?->level_set ?? '';
    $courseTitle = $item?->course_title ?? '';
    $examDate = $item?->exam_date ?? '';
    $examTime = $item?->exam_time ?? '';
    $badgeCode = strtoupper((string) ($template->badge_code ?: 'CSC'));
    $showCandidateName = (bool) $template->show_candidate_name;

    $instructionCount = count($instructions);
    $estimatedInstructionLines = 0;
    foreach ($instructions as $idx => $rule) {
        $textLength = mb_strlen(($idx + 1).'. '.trim((string) $rule));
        $estimatedInstructionLines += max(1, (int) ceil($textLength / 62));
    }
    $effectiveInstructionLines = $estimatedInstructionLines + ($showCandidateName ? 1 : 0);

    $instructionMetrics = match (true) {
        $effectiveInstructionLines <= 8 => [
            'a5' => '8.8pt', 'a3' => '12pt', 'portrait' => '11.6pt',
            'lh' => '1.6', 'gap_a5' => '3.2mm', 'gap_lg' => '4.5mm',
        ],
        $effectiveInstructionLines <= 15 => [
            'a5' => '7.8pt', 'a3' => '10.6pt', 'portrait' => '10.4pt',
            'lh' => '1.5', 'gap_a5' => '1.2mm', 'gap_lg' => '1.8mm',
        ],
        $effectiveInstructionLines <= 20 => [
            'a5' => '7.1pt', 'a3' => '9.6pt', 'portrait' => '9.4pt',
            'lh' => '1.38', 'gap_a5' => '0.9mm', 'gap_lg' => '1.3mm',
        ],
        $effectiveInstructionLines <= 26 => [
            'a5' => '6.3pt', 'a3' => '8.6pt', 'portrait' => '8.4pt',
            'lh' => '1.28', 'gap_a5' => '0.6mm', 'gap_lg' => '0.9mm',
        ],
        default => [
            'a5' => '5.6pt', 'a3' => '7.6pt', 'portrait' => '7.4pt',
            'lh' => '1.2', 'gap_a5' => '0.4mm', 'gap_lg' => '0.6mm',
        ],
    };

    $instrFontSize = $isA3 ? $instructionMetrics['a3'] : ($isFrontOnly ? $instructionMetrics['portrait'] : $instructionMetrics['a5']);
    $instrLineHeight = $instructionMetrics['lh'];
    $instrGap = ($isA3 || $isFrontOnly) ? $instructionMetrics['gap_lg'] : $instructionMetrics['gap_a5'];
    $instrJustify = $instructionCount >= 5 ? 'justify-between' : 'justify-start';

    $sheetStyle = match ($paperSize) {
        'a3_landscape' => 'width: 420mm; height: 297mm;',
        'a4_portrait_front' => 'width: 210mm; height: 297mm;',
        default => 'width: 297mm; height: 210mm;',
    };

    $scaleClass = $isA3 ? 'booklet-a3' : ($isFrontOnly ? 'booklet-portrait' : 'booklet-a4');
@endphp

<div class="booklet-sheet {{ $scaleClass }} relative bg-white overflow-hidden select-none {{ $preview ? 'shadow-lg border border-zinc-200' : '' }}"
    style="{{ $sheetStyle }} color: {{ $accent }}; font-family: Arial, Helvetica, sans-serif;">

    {{-- Repeating Micro-text Security Watermark --}}
    <svg class="absolute inset-0 w-full h-full pointer-events-none" aria-hidden="true">
        <defs>
            <pattern id="wm-{{ $uid }}" width="{{ $patternWidth }}" height="{{ $patternHeight }}" patternUnits="userSpaceOnUse">
                <text x="0" y="4.3" textLength="{{ $patternWidth }}" lengthAdjust="spacing" fill="{{ $accent }}" fill-opacity="0.22" font-size="4.1" font-family="Arial, Helvetica, sans-serif" font-weight="600">
                    {{ $watermarkSingle }}
                </text>
            </pattern>
            <filter id="tint-{{ $uid }}">
                <feColorMatrix type="matrix" values="0.2126 0.7152 0.0722 0 0  0.2126 0.7152 0.0722 0 0  0.2126 0.7152 0.0722 0 0  0 0 0 1 0" />
                <feComponentTransfer>
                    <feFuncR type="table" tableValues="{{ $r }} 1" />
                    <feFuncG type="table" tableValues="{{ $g }} 1" />
                    <feFuncB type="table" tableValues="{{ $b }} 1" />
                </feComponentTransfer>
            </filter>
        </defs>
        <rect x="0" y="0" width="100%" height="100%" fill="url(#wm-{{ $uid }})" />
    </svg>

    <div class="relative z-10 flex w-full h-full">
        {{-- Left Panel: Back Cover Crest --}}
        @unless ($isFrontOnly)
            <div class="w-1/2 h-full flex items-center justify-center relative"
                style="padding: {{ $isA3 ? '18mm' : '12mm' }};">
                @if ($backCrestUrl)
                    <img src="{{ $backCrestUrl }}" alt="{{ $headerTitle }}"
                        class="object-contain max-w-[78%] max-h-[68%]"
                        style="filter: url(#tint-{{ $uid }}); mix-blend-mode: multiply;" />
                @else
                    <div class="rounded-full border-4 flex flex-col items-center justify-center text-center p-6"
                        style="width: {{ $isA3 ? '125mm' : '88mm' }}; height: {{ $isA3 ? '125mm' : '88mm' }}; border-color: {{ $accent }}; background: rgba(255,255,255,0.72);">
                        <div class="font-black tracking-wider uppercase" style="font-size: {{ $isA3 ? '20pt' : '14pt' }};">{{ $headerTitle }}</div>
                        <div class="mt-2 font-bold tracking-widest uppercase px-3 py-1 border-y" style="border-color: {{ $accent }}; font-size: {{ $isA3 ? '13pt' : '9pt' }};">
                            {{ $badgeCode }}
                        </div>
                    </div>
                @endif
            </div>
        @endunless

        {{-- Right Panel (or Full Front-Only Sheet): Front Cover --}}
        <div class="{{ $isFrontOnly ? 'w-full' : 'w-1/2' }} h-full flex flex-col justify-between"
            style="padding: {{ $isA3 ? '9mm 9mm 8mm 8mm' : ($isFrontOnly ? '11mm 12mm' : '6.5mm 6.5mm 6mm 6mm') }}; {{ $isFrontOnly ? '' : 'border-left: 0.35pt dashed rgba(0,0,0,0.08);' }}">

            {{-- Institutional Header --}}
            <div class="flex items-start justify-between gap-2" style="margin-bottom: {{ $isA3 ? '3.5mm' : '2mm' }};">
                <div class="shrink-0 flex items-center justify-center" style="width: {{ $isA3 ? '21mm' : ($isFrontOnly ? '20mm' : '15mm') }}; height: {{ $isA3 ? '21mm' : ($isFrontOnly ? '20mm' : '15mm') }};">
                    @if ($primaryLogoUrl)
                        <img src="{{ $primaryLogoUrl }}" alt="Logo" class="max-w-full max-h-full object-contain"
                            style="filter: url(#tint-{{ $uid }}); mix-blend-mode: multiply;" />
                    @endif
                </div>

                <div class="flex-1 text-center leading-tight px-1">
                    <div class="font-black uppercase tracking-tight"
                        style="font-size: {{ $isA3 ? '15.5pt' : ($isFrontOnly ? '14.5pt' : '11pt') }}; line-height: 1.1;">
                        {{ $headerTitle }}
                    </div>
                    @if ($affiliationText)
                        <div class="font-extrabold uppercase mt-0.5"
                            style="font-size: {{ $isA3 ? '7.5pt' : ($isFrontOnly ? '7pt' : '5.5pt') }}; line-height: 1.15;">
                            {{ __('IN AFFILIATION WITH') }}
                        </div>
                        <div class="font-extrabold uppercase"
                            style="font-size: {{ $isA3 ? '10.5pt' : ($isFrontOnly ? '10pt' : '7.5pt') }}; line-height: 1.15;">
                            {{ $affiliationText }}
                        </div>
                    @endif
                    @if ($addressText)
                        <div class="font-semibold mt-0.5"
                            style="font-size: {{ $isA3 ? '8pt' : ($isFrontOnly ? '7.5pt' : '5.8pt') }}; line-height: 1.15;">
                            ADDRESS: {{ $addressText }}
                        </div>
                    @endif
                </div>

                <div class="shrink-0 flex items-center justify-center" style="width: {{ $isA3 ? '21mm' : ($isFrontOnly ? '20mm' : '15mm') }}; height: {{ $isA3 ? '21mm' : ($isFrontOnly ? '20mm' : '15mm') }};">
                    @if ($secondaryLogoUrl)
                        <img src="{{ $secondaryLogoUrl }}" alt="Affiliate Logo" class="max-w-full max-h-full object-contain"
                            style="filter: grayscale(100%) contrast(1.15); mix-blend-mode: multiply;" />
                    @endif
                </div>
            </div>

            {{-- Body Split: Left Candidate Fields + Instructions | Right Serial + Examiner Table --}}
            <div class="flex-1 flex min-h-0" style="gap: {{ $isA3 ? '3.5mm' : '2.2mm' }};">

                {{-- Left Column (Candidate Details + Badge + Instructions + Question Grid) --}}
                <div class="flex-1 flex flex-col justify-between min-w-0">

                    {{-- Candidate Dotted Fields --}}
                    <div class="flex flex-col"
                        style="gap: {{ $isA3 ? '2.4mm' : ($isFrontOnly ? '2.4mm' : '1.5mm') }}; font-size: {{ $isA3 ? '11pt' : ($isFrontOnly ? '10.8pt' : '8.2pt') }}; line-height: 1.45;">
                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Candidate's Adm. No.:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $admNo }}</span>
                        </div>

                        @if ($showCandidateName)
                            <div class="flex items-baseline gap-1">
                                <span class="font-semibold shrink-0">Candidate Name:</span>
                                <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                    style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $candidateName }}</span>
                            </div>
                        @endif

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Department:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $departmentName }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Examination Code:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $examCode }}</span>
                            <span class="font-semibold shrink-0 ml-1">Paper:</span>
                            <span class="w-[28%] border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $paper }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Level (Set):</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $levelSet }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Course:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $courseTitle }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Date:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $examDate }}</span>
                            <span class="font-semibold shrink-0 ml-1">Time:</span>
                            <span class="w-[34%] border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.2em;">{{ $examTime }}</span>
                        </div>
                    </div>

                    {{-- Program / Course Acronym Banner --}}
                    <div class="text-center font-black uppercase tracking-widest leading-none"
                        style="font-size: {{ $isA3 ? '42pt' : ($isFrontOnly ? '40pt' : '30pt') }}; letter-spacing: 0.08em; padding: {{ $isA3 ? '2.5mm 0' : ($isFrontOnly ? '2.5mm 0' : '1.6mm 0') }};">
                        {{ $badgeCode }}
                    </div>

                    {{-- Supervisor Signature Line --}}
                    <div class="flex items-baseline gap-1"
                        style="font-size: {{ $isA3 ? '10.2pt' : ($isFrontOnly ? '10pt' : '7.5pt') }}; margin-bottom: {{ $isA3 ? '2.5mm' : ($isFrontOnly ? '2.5mm' : '1.8mm') }};">
                        <span class="font-bold uppercase shrink-0">SUPERVISOR SIGN.:</span>
                        <span class="flex-1 border-b border-dotted" style="border-color: {{ $accent }}; min-height: 1.1em;"></span>
                    </div>

                    {{-- Instructions to Candidates --}}
                    <div class="flex-1 flex flex-col min-h-0"
                        style="padding-bottom: {{ $isA3 ? '2.5mm' : ($isFrontOnly ? '2.5mm' : '1.8mm') }};">
                        <div class="text-center font-black uppercase tracking-wide shrink-0"
                            style="font-size: {{ $isA3 ? '14.5pt' : ($isFrontOnly ? '14pt' : '10.5pt') }}; margin-bottom: {{ $isA3 ? '2.5mm' : ($isFrontOnly ? '2.5mm' : '1.8mm') }};">
                            INSTRUCTION TO CANDIDATES
                        </div>
                        <div class="flex-1 flex flex-col {{ $instrJustify }} font-semibold"
                            style="font-size: {{ $instrFontSize }}; line-height: {{ $instrLineHeight }}; gap: {{ $instrGap }};">
                            @foreach ($instructions as $idx => $rule)
                                <div>{{ $idx + 1 }}. {{ $rule }}</div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Bottom Candidate Question Index Boxes --}}
                    <div class="grid border shrink-0"
                        style="grid-template-columns: repeat({{ $questionBoxes }}, minmax(0, 1fr)); border-color: {{ $accent }}; border-width: 1.2px; height: {{ $isA3 ? '10.5mm' : ($isFrontOnly ? '10mm' : '7.8mm') }};">
                        @for ($i = 0; $i < $questionBoxes; $i++)
                            <div class="h-full {{ $i < $questionBoxes - 1 ? 'border-r' : '' }}"
                                style="border-color: {{ $accent }}; border-width: 1px;"></div>
                        @endfor
                    </div>
                </div>

                {{-- Right Column: Serial Number + For Examiner's Use Only Table --}}
                <div class="flex flex-col shrink-0" style="width: 28%;">
                    <div class="flex items-baseline gap-1 mb-1"
                        style="font-size: {{ $isA3 ? '10pt' : ($isFrontOnly ? '9.8pt' : '7.2pt') }};">
                        <span class="font-bold uppercase shrink-0">SERIAL NO.</span>
                        <span class="flex-1 border-b border-dotted font-mono font-black text-zinc-900 text-right px-0.5 truncate"
                            style="border-color: {{ $accent }};">{{ $serialNumber }}</span>
                    </div>

                    <table class="w-full flex-1 border-collapse text-center"
                        style="border: 1.4px solid {{ $accent }}; font-size: {{ $isA3 ? '9pt' : ($isFrontOnly ? '8.8pt' : '6.6pt') }};">
                        <thead>
                            <tr>
                                <th colspan="2" class="font-bold py-1 leading-tight"
                                    style="border-bottom: 1.4px solid {{ $accent }};">
                                    For Examiner's<br>Use Only
                                </th>
                            </tr>
                            <tr>
                                <th class="font-bold py-0.5 w-1/2 leading-tight"
                                    style="border-right: 1px solid {{ $accent }}; border-bottom: 1.2px solid {{ $accent }};">
                                    Question<br>Number
                                </th>
                                <th class="font-bold py-0.5 w-1/2 align-bottom"
                                    style="border-bottom: 1.2px solid {{ $accent }};">
                                    Mark
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @for ($rIdx = 0; $rIdx < $examinerRows; $rIdx++)
                                <tr>
                                    <td style="border-right: 1px solid {{ $accent }}; border-bottom: 0.75px solid {{ $accent }};">&nbsp;</td>
                                    <td style="border-bottom: 0.75px solid {{ $accent }};">&nbsp;</td>
                                </tr>
                            @endfor
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="font-bold uppercase"
                                    style="border-top: 1.2px solid {{ $accent }}; border-right: 1px solid {{ $accent }}; height: {{ $isA3 ? '10.5mm' : ($isFrontOnly ? '10mm' : '7.5mm') }};">
                                    TOTAL
                                </td>
                                <td style="border-top: 1.2px solid {{ $accent }};">&nbsp;</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
