<?php

use App\Models\StaffAttendancePoint;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print QR Check-In Poster')] class extends Component
{
    public StaffAttendancePoint $point;

    public function mount(StaffAttendancePoint $point): void
    {
        Gate::authorize('staff_attendance.manage');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && (int) $point->institution_id !== (int) $user->institution_id) {
            abort(403);
        }

        $this->point = $point->load(['institution', 'department']);
    }
}; ?>

@php
    $printFilename = \App\Support\PrintFilename::make([
        'Attendance-QR-Poster',
        $point->institution?->acronym ?: $point->institution?->name,
        $point->department?->name,
        $point->name,
    ], 'Attendance-QR-Poster');
@endphp

<div class="min-h-screen pb-12 print:min-h-0 print:h-auto print:pb-0 print:bg-white print:p-0" data-print-title="{{ $printFilename }}" data-print-title-immediate>
    <div class="print:hidden sticky top-0 z-30 mb-6 border-b border-zinc-200/80 dark:border-zinc-800/80 bg-white/90 dark:bg-zinc-950/90 backdrop-blur-md">
        <div class="max-w-2xl mx-auto px-4 py-3 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
            <flux:button variant="ghost" icon="arrow-left" :href="route('cms.staff-attendance.manage', ['tab' => 'qr_points'])" wire:navigate class="w-full sm:w-auto justify-center">
                {{ __('Back to QR Locations') }}
            </flux:button>
            <flux:button variant="primary" icon="printer" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})" class="w-full sm:w-auto justify-center">
                {{ __('Print / Save Poster') }}
            </flux:button>
        </div>
    </div>

    <div class="px-4 print:px-0">
        <div class="max-w-2xl mx-auto bg-white text-zinc-900 border border-zinc-200 border-t-8 border-t-accent rounded-2xl shadow-xl p-6 sm:p-10 text-center space-y-6 print:shadow-none print:border-0 print:border-t-8">
            <div class="space-y-2 border-b border-zinc-200 pb-5">
                @if($point->institution?->logo_url)
                    <img src="{{ $point->institution->logo_url }}" alt="{{ $point->institution->name }}" class="h-16 mx-auto object-contain mb-2" />
                @endif
                <h1 class="text-xl sm:text-2xl font-extrabold uppercase tracking-tight">
                    {{ $point->institution?->name ?? config('app.name') }}
                </h1>
                @if($point->department)
                    <p class="text-xs font-semibold uppercase tracking-widest text-zinc-500">{{ $point->department->name }}</p>
                @endif
                <div class="inline-block px-4 py-1 rounded-full bg-zinc-100 border border-zinc-200 text-xs font-bold uppercase tracking-widest mt-2">
                    {{ __('Lecturer QR Check-In Station') }}
                </div>
            </div>

            <div class="space-y-1">
                <h2 class="text-2xl sm:text-3xl font-black text-zinc-900">{{ $point->name }}</h2>
                <p class="text-xs text-zinc-500">
                    {{ __('On-Premise Geofence:') }} {{ $point->radius_meters }}m {{ __('radius around this venue') }}
                </p>
            </div>

            <div class="flex justify-center py-2">
                <div class="p-4 bg-white border-2 border-zinc-900 rounded-2xl inline-block">
                    <img src="{{ $point->qrImageUrl(320) }}" alt="{{ __('QR Code for') }} {{ $point->name }}" class="size-64 sm:size-72 object-contain" />
                </div>
            </div>

            <div class="text-left bg-zinc-50 border border-zinc-200 rounded-xl p-4 sm:p-5 space-y-2 text-xs sm:text-sm text-zinc-700">
                <p class="font-bold uppercase tracking-wider text-zinc-900">{{ __('How Lecturers Check In:') }}</p>
                <ol class="list-decimal list-inside space-y-1">
                    <li>{{ __('Scan this QR code with your smartphone camera while inside the venue.') }}</li>
                    <li>{{ __('Allow GPS location access to confirm you are on premise.') }}</li>
                    <li>{{ __('Enter your Phone Number, Email, or Staff ID and select your course & duration (1h or 2h).') }}</li>
                    <li>{{ __('Confirm with your portal password and snap a quick live selfie.') }}</li>
                </ol>
            </div>

            <div class="pt-2 border-t border-zinc-100 text-[11px] font-mono text-zinc-400 break-all">
                {{ $point->publicScanUrl() }}
            </div>
        </div>
    </div>
</div>
