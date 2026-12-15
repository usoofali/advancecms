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
    $watermarkChunk = strtoupper($watermarkBase).' * '.strtoupper($watermarkBase).' * ';

    $primaryLogoUrl = $inst?->logo_path ? \Illuminate\Support\Facades\Storage::url($inst->logo_path) : null;
    $secondaryLogoUrl = $template->secondary_logo_url;
    $backCrestUrl = $template->back_crest_url ?: $primaryLogoUrl;

    $instructions = is_array($template->instructions) && count($template->instructions) > 0
        ? $template->instructions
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
            <pattern id="wm-{{ $uid }}" width="260" height="7" patternUnits="userSpaceOnUse">
                <text x="0" y="5.5" fill="{{ $accent }}" fill-opacity="0.22" font-size="4.4" font-family="Arial, Helvetica, sans-serif" font-weight="600" letter-spacing="0.2">
                    {{ $watermarkChunk }}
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
                            style="filter: url(#tint-{{ $uid }}); mix-blend-mode: multiply;" />
                    @endif
                </div>
            </div>

            {{-- Body Split: Left Candidate Fields + Instructions | Right Serial + Examiner Table --}}
            <div class="flex-1 flex min-h-0" style="gap: {{ $isA3 ? '3.5mm' : '2.2mm' }};">

                {{-- Left Column (Candidate Details + Badge + Instructions + Question Grid) --}}
                <div class="flex-1 flex flex-col justify-between min-w-0">

                    {{-- Candidate Dotted Fields --}}
                    <div class="space-y-0.5" style="font-size: {{ $isA3 ? '9.5pt' : ($isFrontOnly ? '9.5pt' : '7pt') }}; line-height: 1.35;">
                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Candidate's Adm. No.:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $admNo }}</span>
                        </div>

                        @if ($showCandidateName)
                            <div class="flex items-baseline gap-1">
                                <span class="font-semibold shrink-0">Candidate Name:</span>
                                <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                    style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $candidateName }}</span>
                            </div>
                        @endif

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Department:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $departmentName }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Examination Code:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $examCode }}</span>
                            <span class="font-semibold shrink-0 ml-1">Paper:</span>
                            <span class="w-[28%] border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $paper }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Level (Set):</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $levelSet }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Course:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $courseTitle }}</span>
                        </div>

                        <div class="flex items-baseline gap-1">
                            <span class="font-semibold shrink-0">Date:</span>
                            <span class="flex-1 border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $examDate }}</span>
                            <span class="font-semibold shrink-0 ml-1">Time:</span>
                            <span class="w-[34%] border-b border-dotted font-bold text-zinc-900 px-1 truncate"
                                style="border-color: {{ $accent }}; min-height: 1.15em;">{{ $examTime }}</span>
                        </div>
                    </div>

                    {{-- Program / Course Acronym Banner --}}
                    <div class="text-center font-black uppercase tracking-widest leading-none my-0.5"
                        style="font-size: {{ $isA3 ? '38pt' : ($isFrontOnly ? '36pt' : '27pt') }}; letter-spacing: 0.08em;">
                        {{ $badgeCode }}
                    </div>

                    {{-- Supervisor Signature Line --}}
                    <div class="flex items-baseline gap-1" style="font-size: {{ $isA3 ? '8.5pt' : ($isFrontOnly ? '8.5pt' : '6.4pt') }};">
                        <span class="font-bold uppercase shrink-0">SUPERVISOR SIGN.:</span>
                        <span class="flex-1 border-b border-dotted" style="border-color: {{ $accent }}; min-height: 1em;"></span>
                    </div>

                    {{-- Instructions to Candidates --}}
                    <div class="flex-1 flex flex-col justify-center py-1">
                        <div class="text-center font-black uppercase tracking-wide"
                            style="font-size: {{ $isA3 ? '12.5pt' : ($isFrontOnly ? '12pt' : '9pt') }}; margin-bottom: {{ $isA3 ? '2mm' : '1mm' }};">
                            INSTRUCTION TO CANDIDATES
                        </div>
                        <div class="space-y-1 font-semibold"
                            style="font-size: {{ $isA3 ? '8.6pt' : ($isFrontOnly ? '8.4pt' : '6.3pt') }}; line-height: 1.32;">
                            @foreach ($instructions as $idx => $rule)
                                <div>{{ $idx + 1 }}. {{ $rule }}</div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Bottom Candidate Question Index Boxes --}}
                    <div class="grid border"
                        style="grid-template-columns: repeat({{ $questionBoxes }}, minmax(0, 1fr)); border-color: {{ $accent }}; border-width: 1.2px; height: {{ $isA3 ? '10.5mm' : ($isFrontOnly ? '10mm' : '7.5mm') }};">
                        @for ($i = 0; $i < $questionBoxes; $i++)
                            <div class="h-full {{ $i < $questionBoxes - 1 ? 'border-r' : '' }}"
                                style="border-color: {{ $accent }}; border-width: 1px;"></div>
                        @endfor
                    </div>
                </div>

                {{-- Right Column: Serial Number + For Examiner's Use Only Table --}}
                <div class="flex flex-col shrink-0" style="width: 28%;">
                    <div class="flex items-baseline gap-1 mb-1"
                        style="font-size: {{ $isA3 ? '9.5pt' : ($isFrontOnly ? '9pt' : '6.8pt') }};">
                        <span class="font-bold uppercase shrink-0">SERIAL NO.</span>
                        <span class="flex-1 border-b border-dotted font-mono font-black text-zinc-900 text-right px-0.5 truncate"
                            style="border-color: {{ $accent }};">{{ $serialNumber }}</span>
                    </div>

                    <table class="w-full flex-1 border-collapse text-center"
                        style="border: 1.4px solid {{ $accent }}; font-size: {{ $isA3 ? '8.5pt' : ($isFrontOnly ? '8.2pt' : '6.2pt') }};">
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
