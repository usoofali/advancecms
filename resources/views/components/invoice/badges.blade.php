@props(['invoice'])

@if ($invoice)
    <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 whitespace-nowrap">
        {{ $invoice->categoryLabel() }}
    </span>
    @if ($semesterLabel = $invoice->semesterLabel())
        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/60 whitespace-nowrap">
            {{ $semesterLabel }}
        </span>
    @endif
@endif
